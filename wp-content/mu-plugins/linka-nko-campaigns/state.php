<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Empty is allowed in drafts; arithmetic never passes through floating point. */
function linka_nko_campaign_goal($rubles): int
{
    if ($rubles === '') {
        return 0;
    }
    if (!is_string($rubles) || !preg_match('/^[1-9][0-9]*$/D', $rubles)) {
        throw new InvalidArgumentException('Цель: положительное целое число рублей.');
    }
    $limit = (string) intdiv(PHP_INT_MAX, 100);
    if (strlen($rubles) > strlen($limit) || (strlen($rubles) === strlen($limit) && strcmp($rubles, $limit) > 0)) {
        throw new InvalidArgumentException('Сумма цели слишком велика.');
    }
    return (int) $rubles * 100;
}

/** Pure state transition; caller serializes it against payment writes. */
function linka_nko_campaign_transition(object $old, array $fields, bool $publish, int $collected, bool $close = false): array
{
    if (!in_array($fields['kind'], ['project', 'person'], true)) {
        throw new InvalidArgumentException('Выберите проект или персональный сбор.');
    }
    if (!empty($old->published_at)) {
        if ($fields['goal_kopeks'] <= 0) {
            throw new InvalidArgumentException('У опубликованного сбора должна оставаться положительная цель.');
        }
        foreach (['kind', 'purpose', 'beneficiary'] as $key) {
            if ($fields[$key] !== $old->$key) {
                throw new InvalidArgumentException('После первой публикации нельзя менять вид, назначение или получателя сбора.');
            }
        }
    }
    $complete = $fields['goal_kopeks'] > 0 && $fields['purpose'] !== '' && $fields['beneficiary'] !== ''
        && $fields['legal_checked'] && ($fields['kind'] !== 'person'
            || $fields['consent_confirmed']);
    $state = $old->state;
    if ($state === 'draft' && $publish && $complete) {
        $state = 'active';
    }
    if ($state === 'active' && ($close || ($fields['goal_kopeks'] > 0 && $collected >= $fields['goal_kopeks']))) {
        $state = 'closed';
    }
    // Closed is terminal, even after refunds or raising the goal.
    return array_merge($fields, ['state' => $state, 'publish_allowed' => $complete]);
}

/** Recheck under the row lock before reserving any new payment. */
function linka_nko_campaign_can_receive(object $row): bool
{
    return linka_nko_campaign_payments_enabled() && $row->state === 'active'
        && (int) $row->goal_kopeks > 0 && !empty($row->published_at) && (bool) $row->legal_checked
        && !empty($row->materials_public)
        && ($row->kind !== 'person' || (bool) $row->consent_confirmed)
        && get_post_status((int) $row->campaign_id) === 'publish';
}
