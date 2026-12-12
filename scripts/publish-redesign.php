<?php
/**
 * CLI only, install OUTSIDE WP_ROOT; no WP-CLI or network required.
 *
 * WP_ROOT=/srv/wordpress php publish-redesign.php export HEADER_LOCATION FOOTER_LOCATION > baseline.json
 * WP_ROOT=... php publish-redesign.php check baseline.json pages.json
 * WP_ROOT=... php publish-redesign.php apply baseline.json pages.json /private/backup/receipt.json
 * WP_ROOT=... php publish-redesign.php rollback /private/backup/receipt.json
 * php publish-redesign.php --self-test
 *
 * JSON backups/receipt MUST stay outside webroot. Apply requires a prior check,
 * external DB backup. Direct SQL deliberately avoids save
 * hooks (and their irreversible side effects); revisions are retained.
 * The receipt is fsynced BEFORE commit; a DB journal proves whether it committed.
 * No automatic retry after errors. Keep the receipt even if the command fails.
 */
declare(strict_types=1);

const REDESIGN_PATHS = [
    'about', 'contacts', 'programs', 'programs/type', 'programs/play',
    'programs/looks', 'programs/show', 'programs/paperboard', 'programs/gridmath',
    'articles', 'articles/eye-tracker-basics', 'articles/eye-tracker-assessment',
    'publications', 'requisites',
];
const REDESIGN_HEADER = [
    ['Программы', '/programs/'], ['Консультации', '/#consultations'],
    ['Материалы', '/articles/'], ['Об АНО', '/about/'], ['Пожертвовать', '/donate/'],
];
const REDESIGN_FOOTER = [
    ['Контакты', '/contacts/'],
    ['Документы', '/documents/'], ['Отчеты', '/reports/'],
    ['Реквизиты', '/requisites/'], ['Сборы', '/fundraising/'],
    ['Политика обработки персональных данных', '/privacy-policy/'],
];

function need(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function digest($value): string {
    return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function seal(array $value): array {
    $value['sha256'] = digest($value);
    return $value;
}

function unseal(array $value): array {
    $hash = $value['sha256'] ?? '';
    unset($value['sha256']);
    need(is_string($hash) && hash_equals(digest($value), $hash), 'Invalid snapshot hash');
    return $value;
}

function outside(string $path): void {
    $root = realpath(getenv('WP_ROOT') ?: '');
    $real = realpath($path);
    if ($real === false) {
        $parent = realpath(dirname($path));
        need($parent !== false, 'Missing parent directory: ' . $path);
        $real = $parent . '/' . basename($path);
    }
    need($root !== false && $real !== $root && !str_starts_with($real, $root . '/'),
        'Script and JSON must be outside WP_ROOT');
}

function read_json(string $path): array {
    outside($path);
    $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    need(is_array($data), 'Expected JSON object');
    return $data;
}

function query(string $sql) {
    global $wpdb;
    $result = $wpdb->query($sql);
    need($result !== false, 'Database operation failed (details suppressed)');
    return $result;
}

function rows(string $sql): array {
    global $wpdb;
    $result = $wpdb->get_results($sql, ARRAY_A);
    need($wpdb->last_error === '' && is_array($result), 'Database read failed');
    return $result;
}

function insert_row(string $table, array $row): int {
    global $wpdb;
    need($wpdb->insert($table, $row) !== false, 'Database insert failed');
    return (int) $wpdb->insert_id;
}

function update_row(string $table, array $values, array $where): void {
    global $wpdb;
    need($wpdb->update($table, $values, $where) !== false, 'Database update failed');
}

function post_state(int $id): array {
    global $wpdb;
    $post = rows($wpdb->prepare("SELECT * FROM $wpdb->posts WHERE ID=%d", $id));
    need(count($post) === 1, 'Missing post ' . $id);
    return ['post' => $post[0], 'meta' => rows($wpdb->prepare(
        "SELECT * FROM $wpdb->postmeta WHERE post_id=%d ORDER BY meta_id", $id))];
}

function editable(?array $state): void {
    if (!$state) {
        return;
    }
    foreach ($state['meta'] as $meta) {
        if ($meta['meta_key'] === '_edit_lock') {
            $timestamp = (int) explode(':', $meta['meta_value'])[0];
            $window = function_exists('apply_filters') ? (int) apply_filters('wp_check_post_lock_window', 150) : 150;
            need($timestamp < time() - max(150, $window), 'Active edit lock on post ' . $state['post']['ID']);
        }
    }
}

function find_page(string $path): ?array {
    global $wpdb;
    $parent = 0;
    foreach (explode('/', $path) as $slug) {
        // Pages and attachments share the page namespace; nav menu items do not.
        $found = rows($wpdb->prepare(
            "SELECT ID,post_type,post_status FROM $wpdb->posts WHERE post_parent=%d AND post_name=%s AND post_type IN ('page','attachment')",
            $parent, $slug));
        need(count($found) <= 1, 'Ambiguous path: ' . $path);
        if (!$found) {
            return null;
        }
        need($found[0]['post_type'] === 'page' && $found[0]['post_status'] === 'publish',
            'Path is occupied by a non-published page: ' . $path);
        $parent = (int) $found[0]['ID'];
    }
    return post_state($parent);
}

function menu_state(int $id): array {
    global $wpdb;
    $term = rows($wpdb->prepare(
        "SELECT t.*,tt.term_taxonomy_id,tt.taxonomy,tt.description,tt.parent,tt.count
         FROM $wpdb->terms t JOIN $wpdb->term_taxonomy tt ON tt.term_id=t.term_id
         WHERE t.term_id=%d AND tt.taxonomy='nav_menu'", $id));
    need(count($term) === 1, 'Missing or ambiguous menu ' . $id);
    $items = [];
    foreach (rows($wpdb->prepare(
        "SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->term_relationships r ON r.object_id=p.ID
         WHERE r.term_taxonomy_id=%d ORDER BY p.menu_order,p.ID", $term[0]['term_taxonomy_id'])) as $row) {
        $state = post_state((int) $row['ID']);
        $item = wp_setup_nav_menu_item(new WP_Post((object) $state['post']));
        $state['label'] = $item->title;
        $state['url'] = $item->url;
        $state['order'] = (int) $item->menu_order;
        $items[] = $state;
    }
    return ['term' => $term[0], 'items' => $items];
}

function theme_state(): array {
    global $wpdb, $theme_option;
    $record = rows($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s", $theme_option));
    need(count($record) === 1, 'Missing theme mods');
    $mods = unserialize($record[0]['option_value'], ['allowed_classes' => false]);
    need(is_array($mods) && is_array($mods['nav_menu_locations'] ?? null), 'Invalid menu assignments');
    return $mods;
}

function location_state(array $slots): array {
    $mods = theme_state();
    $state = [];
    foreach ($slots as $slot) {
        $id = (int) ($mods['nav_menu_locations'][$slot] ?? 0);
        $state[$slot] = ['id' => $id, 'assigned' => array_key_exists($slot, $mods['nav_menu_locations']),
            'menu' => $id ? menu_state($id) : null];
    }
    return $state;
}

function baseline(array $slots): array {
    need(count($slots) === 2 && $slots[0] !== $slots[1], 'Two distinct menu locations required');
    $registered = get_registered_nav_menus();
    foreach ($slots as $slot) {
        need(isset($registered[$slot]), 'Unknown registered menu location: ' . $slot);
    }
    $pages = [];
    foreach (REDESIGN_PATHS as $path) {
        $pages[$path] = find_page($path);
    }
    return ['version' => 1, 'site' => home_url('/'), 'stylesheet' => get_option('stylesheet'),
        'slots' => $slots, 'pages' => $pages, 'menus' => location_state($slots)];
}

function valid_bundle(array $bundle): void {
    need(($bundle['version'] ?? null) === 1 && isset($bundle['pages']) && is_array($bundle['pages']),
        'Invalid bundle');
    $keys = array_keys($bundle['pages']);
    $expected = REDESIGN_PATHS;
    sort($keys);
    sort($expected);
    need($keys === $expected, 'Bundle must contain exactly the 14 allowed paths');
    foreach ($bundle['pages'] as $path => $page) {
        need(is_array($page) && count($page) === 2
            && is_string($page['title'] ?? null) && trim($page['title']) !== ''
            && is_string($page['content'] ?? null) && trim($page['content']) !== '', 'Invalid page: ' . $path);
        need(!preg_match('/<(?:script|iframe|form|input|h1)\b|\[[A-Za-z_][\w-]*(?:\s|\/|\])/i', $page['content']),
            'Active HTML/H1/shortcode rejected: ' . $path);
        need(strip_tags($page['title']) === $page['title'], 'HTML title rejected: ' . $path);
        if (function_exists('wp_kses_post')) {
            need(wp_kses_post($page['content']) === $page['content'], 'Unsafe HTML rejected: ' . $path);
        }
    }
}

function check_baseline(array $before, array $bundle): void {
    valid_bundle($bundle);
    need(($before['version'] ?? null) === 1 && isset($before['slots']), 'Invalid baseline');
    need(digest(baseline($before['slots'])) === digest($before), 'Baseline changed: pages, titles, modified dates or menus');
    foreach ($before['pages'] as $state) {
        editable($state);
    }
    foreach ($before['menus'] as $menu) {
        foreach ($menu['menu']['items'] ?? [] as $item) {
            editable($item);
        }
    }
    // These are links only; none of these target pages are modified.
    foreach (['fundraising', 'donate', 'documents', 'reports', 'privacy-policy'] as $path) {
        need(find_page($path) !== null, 'Required public route missing: /' . $path . '/');
    }
}

function new_post(array $values): int {
    global $wpdb;
    $now = current_time('mysql');
    $gmt = current_time('mysql', true);
    return insert_row($wpdb->posts, array_merge([
        'post_author' => 0, 'post_date' => $now, 'post_date_gmt' => $gmt,
        'post_content' => '', 'post_title' => '', 'post_excerpt' => '', 'post_status' => 'publish',
        'comment_status' => 'closed', 'ping_status' => 'closed', 'post_password' => '',
        'post_name' => '', 'to_ping' => '', 'pinged' => '', 'post_modified' => $now,
        'post_modified_gmt' => $gmt, 'post_content_filtered' => '', 'post_parent' => 0,
        'guid' => '', 'menu_order' => 0, 'post_type' => 'page', 'post_mime_type' => '', 'comment_count' => 0,
    ], $values));
}

function new_menu(string $name, array $items): int {
    global $wpdb;
    need(!rows($wpdb->prepare("SELECT term_id FROM $wpdb->terms WHERE name=%s OR slug=%s", $name, $name)),
        'Menu name collision');
    $id = insert_row($wpdb->terms, ['name' => $name, 'slug' => $name, 'term_group' => 0]);
    $taxonomy = insert_row($wpdb->term_taxonomy, [
        'term_id' => $id, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => count($items),
    ]);
    foreach ($items as $order => [$title, $url]) {
        $item = new_post(['post_type' => 'nav_menu_item', 'post_title' => $title, 'menu_order' => $order + 1,
            'post_name' => 'redesign-' . $id . '-' . ($order + 1)]);
        $meta = [
            '_menu_item_type' => 'custom', '_menu_item_menu_item_parent' => '0',
            '_menu_item_object_id' => (string) $item, '_menu_item_object' => 'custom',
            '_menu_item_target' => '', '_menu_item_classes' => serialize([]),
            '_menu_item_xfn' => '', '_menu_item_url' => $url,
        ];
        foreach ($meta as $key => $value) {
            insert_row($wpdb->postmeta, ['post_id' => $item, 'meta_key' => $key, 'meta_value' => $value]);
        }
        insert_row($wpdb->term_relationships, ['object_id' => $item, 'term_taxonomy_id' => $taxonomy, 'term_order' => 0]);
    }
    return $id;
}

function assign_menus(array $assignments): void {
    global $wpdb, $theme_option;
    $mods = theme_state();
    foreach ($assignments as $slot => $id) {
        if ($id === null) {
            unset($mods['nav_menu_locations'][$slot]);
        } else {
            $mods['nav_menu_locations'][$slot] = $id;
        }
    }
    update_row($wpdb->options, ['option_value' => serialize($mods)], ['option_name' => $theme_option]);
}

function save_receipt(string $path, array $receipt): void {
    outside($path);
    $handle = fopen($path, 'x');
    need($handle !== false, 'Receipt already exists or cannot be created');
    try {
        need(chmod($path, 0600), 'Cannot protect receipt');
        $json = json_encode(seal($receipt), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        need(fwrite($handle, $json) === strlen($json) && fflush($handle) && fsync($handle), 'Cannot persist receipt');
    } finally {
        fclose($handle);
    }
}

function apply_redesign(array $before, array $bundle, string $receipt_path): void {
    global $wpdb;
    check_baseline($before, $bundle);
    $run = bin2hex(random_bytes(12));
    $receipt = ['version' => 1, 'run' => $run, 'site' => $before['site'],
        'stylesheet' => $before['stylesheet'], 'before' => $before, 'after' => [], 'menus' => []];
    foreach (REDESIGN_PATHS as $path) {
        $old = $before['pages'][$path];
        $page = $bundle['pages'][$path];
        if ($old && $old['post']['post_title'] === $page['title'] && $old['post']['post_content'] === $page['content']) {
            continue;
        }
        if ($old) {
            $id = (int) $old['post']['ID'];
            // Preserve a native revision, without executing plugin save hooks.
            new_post(['post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $id,
                'post_name' => $id . '-revision-v1', 'post_title' => $old['post']['post_title'],
                'post_content' => $old['post']['post_content'], 'post_excerpt' => $old['post']['post_excerpt']]);
            update_row($wpdb->posts, ['post_title' => $page['title'], 'post_content' => $page['content'],
                'post_modified' => current_time('mysql'), 'post_modified_gmt' => current_time('mysql', true)], ['ID' => $id]);
        } else {
            $parent_path = str_contains($path, '/') ? dirname($path) : '';
            $parent = $parent_path === '' ? null : find_page($parent_path);
            need($parent_path === '' || $parent !== null, 'Missing parent: ' . $path);
            $id = new_post(['post_title' => $page['title'], 'post_content' => $page['content'],
                'post_name' => basename($path), 'post_parent' => $parent ? (int) $parent['post']['ID'] : 0]);
            update_row($wpdb->posts, ['guid' => home_url('/?page_id=' . $id)], ['ID' => $id]);
        }
        need((int) find_page($path)['post']['ID'] === $id, 'Unexpected new path: ' . $path);
        $receipt['after'][$path] = post_state($id);
    }
    $assignments = [];
    foreach ([$before['slots'][0] => REDESIGN_HEADER, $before['slots'][1] => REDESIGN_FOOTER] as $slot => $items) {
        $previous = $before['menus'][$slot];
        $existing = array_map(static fn($item) => [$item['label'], $item['url']], $previous['menu']['items'] ?? []);
        if ($existing === $items) {
            $receipt['menus'][$slot] = $previous;
            continue;
        }
        $id = new_menu('linka-redesign-' . $run . '-' . count($assignments), $items);
        $assignments[$slot] = $id;
        $receipt['menus'][$slot] = ['id' => $id, 'assigned' => true, 'menu' => menu_state($id)];
    }
    if ($assignments) assign_menus($assignments);
    $key = '_linka_redesign_' . $run;
    need(!rows($wpdb->prepare("SELECT option_id FROM $wpdb->options WHERE option_name=%s", $key)), 'Journal collision');
    insert_row($wpdb->options, ['option_name' => $key, 'option_value' => digest($receipt), 'autoload' => 'no']);
    save_receipt($receipt_path, $receipt);
}

function rollback_redesign(array $receipt): void {
    global $wpdb;
    need(($receipt['version'] ?? null) === 1 && preg_match('/^[a-f0-9]{24}$/', $receipt['run'] ?? '') === 1,
        'Invalid receipt');
    need($receipt['site'] === home_url('/') && $receipt['stylesheet'] === get_option('stylesheet'), 'Wrong site/theme');
    $key = '_linka_redesign_' . $receipt['run'];
    $journal = rows($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s", $key));
    need(count($journal) === 1 && hash_equals($journal[0]['option_value'], digest($receipt)),
        'Apply not committed, receipt changed, or already rolled back');
    $before = $receipt['before'];
    need(digest(location_state($before['slots'])) === digest($receipt['menus']), 'New menus edited or reassigned');
    foreach ($before['menus'] as $old) {
        if ($old['id']) need(digest(menu_state($old['id'])) === digest($old['menu']), 'Old menu edited since export');
    }
    foreach ($receipt['after'] as $path => $state) {
        $live = find_page($path);
        need(digest($live) === digest($state), 'Later page edit blocks rollback: ' . $path);
        editable($live);
    }
    // Restoring a menu with a live editor lock would race that editor's save.
    foreach (array_merge(array_values($before['menus']), array_values($receipt['menus'])) as $menu) {
        foreach ($menu['menu']['items'] ?? [] as $item) {
            editable($item);
        }
    }
    foreach ($receipt['after'] as $path => $state) {
        $id = (int) $state['post']['ID'];
        $old = $before['pages'][$path];
        if ($old === null) {
            // Do not unpublish a new parent that an editor has since given children.
            $allowed = array_map(fn($s) => (int) $s['post']['ID'], array_values($receipt['after']));
            foreach (rows($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_parent=%d AND post_type<>'revision'", $id)) as $child) {
                need(in_array((int) $child['ID'], $allowed, true), 'New child blocks rollback');
            }
            update_row($wpdb->posts, ['post_status' => 'draft'], ['ID' => $id]);
        } else {
            $restore = array_intersect_key($old['post'], array_flip([
                'post_title', 'post_content', 'post_modified', 'post_modified_gmt',
            ]));
            update_row($wpdb->posts, $restore, ['ID' => $id]);
        }
    }
    assign_menus(array_map(fn($old) => $old['assigned'] ? $old['id'] : null, $before['menus']));
    update_row($wpdb->options, ['option_value' => 'rolled-back'], ['option_name' => $key]);
    // New menus and revision history are deliberately retained, never deleted.
}

function self_test(): void {
    $pages = [];
    foreach (REDESIGN_PATHS as $path) {
        $pages[$path] = ['title' => 'Тест', 'content' => '<p>Текст</p>'];
    }
    valid_bundle(['version' => 1, 'pages' => $pages]);
    need(count($pages) === 14 && count(REDESIGN_HEADER) === 5, 'Allowlist');
    need(in_array(['Сборы', '/fundraising/'], REDESIGN_FOOTER, true), 'Fundraising route');
    $value = ['title' => 'Тест', 'modified' => '2026-12-01'];
    need(unseal(seal($value)) === $value, 'Snapshot roundtrip');
    $bad = seal($value);
    $bad['title'] = 'Changed';
    try {
        unseal($bad);
        throw new LogicException('Tampered baseline accepted');
    } catch (RuntimeException $expected) {
    }
    $pages['about']['content'] = '[donation_form]';
    try {
        valid_bundle(['version' => 1, 'pages' => $pages]);
        throw new LogicException('Shortcode accepted');
    } catch (RuntimeException $expected) {
    }
    $pages['about']['content'] = '<p>Текст</p>';
    editable(['post' => ['ID' => '1'], 'meta' => [
        ['meta_key' => '_edit_lock', 'meta_value' => '1:2'],
    ]]);
    try {
        editable(['post' => ['ID' => '1'], 'meta' => [
            ['meta_key' => '_edit_lock', 'meta_value' => time() . ':2'],
        ]]);
        throw new LogicException('Active edit lock accepted');
    } catch (RuntimeException $expected) {
    }
    $pages['donate'] = ['title' => 'Forbidden', 'content' => '<p>No</p>'];
    try {
        valid_bundle(['version' => 1, 'pages' => $pages]);
        throw new LogicException('Donation path accepted');
    } catch (RuntimeException $expected) {
    }
    echo "publish-redesign self-test: OK\n";
}

function lock_editorial_rows(array $menus): void {
    global $wpdb, $theme_option;
    rows($wpdb->prepare("SELECT option_id FROM $wpdb->options WHERE option_name=%s FOR UPDATE", $theme_option));
    $ids = [];
    foreach (REDESIGN_PATHS as $path) {
        $matches = rows($wpdb->prepare("SELECT ID FROM $wpdb->posts FORCE INDEX (post_name) WHERE post_name=%s FOR UPDATE", basename($path)));
        foreach ($matches as $row) $ids[(int)$row['ID']] = true;
    }
    foreach ($menus as $menu) {
        if (!$menu['id']) continue;
        rows($wpdb->prepare("SELECT term_id FROM $wpdb->terms WHERE term_id=%d FOR UPDATE", $menu['id']));
        $tax = $menu['menu']['term']['term_taxonomy_id'];
        rows($wpdb->prepare("SELECT term_taxonomy_id FROM $wpdb->term_taxonomy WHERE term_taxonomy_id=%d FOR UPDATE", $tax));
        $members = rows($wpdb->prepare("SELECT object_id FROM $wpdb->term_relationships WHERE term_taxonomy_id=%d FOR UPDATE", $tax));
        foreach ($members as $row) $ids[(int)$row['object_id']] = true;
    }
    ksort($ids);
    foreach (array_keys($ids) as $id) {
        rows($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE ID=%d FOR UPDATE", $id));
        rows($wpdb->prepare("SELECT meta_id FROM $wpdb->postmeta WHERE post_id=%d FOR UPDATE", $id));
    }
}

function main(array $args): void {
    global $wpdb, $theme_option;
    need(PHP_SAPI === 'cli', 'CLI only');
    if ($args === ['--self-test']) {
        self_test();
        return;
    }
    $command = $args[0] ?? '';
    $arity = ['export' => 3, 'check' => 3, 'apply' => 4, 'rollback' => 2];
    need(isset($arity[$command]) && count($args) === $arity[$command], 'See CLI usage in script header');
    $root = realpath(getenv('WP_ROOT') ?: '');
    need($root !== false && is_file($root . '/wp-load.php'), 'WP_ROOT must contain wp-load.php');
    outside(__FILE__);
    $wpdb->suppress_errors(true);
    // Prevent wpdb's reconnect-and-retry from silently losing the transaction.
    // With strict mysqli errors a dropped connection throws before that retry.
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $theme_option = 'theme_mods_' . get_option('stylesheet');
    need(!wp_using_ext_object_cache(), 'Direct editorial updates require the default process-local WP cache');
    need(get_stylesheet() === 'linka-nko', 'Unexpected active theme');
    wp_suspend_cache_addition(true);
    wp_cache_flush();
    $tables = [$wpdb->posts => 'ID', $wpdb->postmeta => 'meta_id', $wpdb->terms => 'term_id',
        $wpdb->term_taxonomy => 'term_taxonomy_id', $wpdb->term_relationships => 'object_id',
        $wpdb->options => 'option_id'];
    foreach ($tables as $table => $primary) {
        $engine = rows($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table));
        need(count($engine) === 1 && strtoupper($engine[0]['ENGINE']) === 'INNODB', 'All core tables must use InnoDB');
    }
    $lock = 'linka-redesign-' . substr(hash('sha256', $wpdb->prefix . home_url('/')), 0, 40);
    $got = rows($wpdb->prepare('SELECT GET_LOCK(%s,0) AS acquired', $lock));
    need((int) $got[0]['acquired'] === 1, 'Another publisher holds the advisory lock');
    $committed = false;
    try {
        query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        query('SET SESSION innodb_lock_wait_timeout=10');
        query('START TRANSACTION');
        if ($command === 'apply' || $command === 'rollback') {
            $expected = unseal(read_json($args[1]));
            $menus = $command === 'apply' ? $expected['menus'] : array_merge(array_values($expected['before']['menus']), array_values($expected['menus']));
            lock_editorial_rows($menus);
        }
        if ($command === 'export') {
            echo json_encode(seal(baseline([$args[1], $args[2]])),
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        } elseif ($command === 'check') {
            check_baseline(unseal(read_json($args[1])), read_json($args[2]));
            echo "check: OK (14 allowed paths; old menus unchanged)\n";
        } elseif ($command === 'apply') {
            outside($args[3]);
            need(!file_exists($args[3]), 'Receipt path must not exist');
            apply_redesign(unseal(read_json($args[1])), read_json($args[2]), $args[3]);
        } else {
            rollback_redesign(unseal(read_json($args[1])));
        }
        if (in_array($command, ['apply', 'rollback'], true)) {
            query('COMMIT');
            $committed = true;
            wp_cache_flush();
            echo $command . ": committed; invalidate page/CDN caches separately\n";
        } else {
            query('ROLLBACK');
        }
    } finally {
        if (!$committed) {
            query('ROLLBACK');
        }
        rows($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

try {
    if ($argc > 1 && $argv[1] !== '--self-test') {
        $root = realpath(getenv('WP_ROOT') ?: '');
        need(PHP_SAPI === 'cli' && $root && is_file($root . '/wp-load.php'), 'WP_ROOT must contain wp-load.php');
        outside(__FILE__);
        define('DISABLE_WP_CRON', true);
        define('WP_USE_THEMES', false);
        require $root . '/wp-load.php';
    }
    main(array_slice($argv, 1));
} catch (Throwable $error) {
    $message = $error instanceof mysqli_sql_exception ? 'Database failure; inspect the receipt/journal before retrying' : $error->getMessage();
    fwrite(STDERR, 'redesign: ' . $message . "\n");
    exit(1);
}
