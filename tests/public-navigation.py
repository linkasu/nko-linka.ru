"""Read-only public HTML checks: python3 -B tests/public-navigation.py BASE_URL."""

import sys
from html.parser import HTMLParser
from urllib.error import HTTPError, URLError
from urllib.parse import urljoin, urlsplit
from urllib.request import Request, urlopen


VOID_TAGS = {
    "area", "base", "br", "col", "embed", "hr", "img", "input",
    "link", "meta", "param", "source", "track", "wbr",
}
MENU = {
    "Программы": ("/programs/", ""),
    "Консультации": ("/", "consultations"),
    "Материалы": ("/articles/", ""),
    "Об АНО": ("/about/", ""),
    "Пожертвовать": ("/donate/", ""),
}
PROGRAMS = {
    "looks": ("смотри", "https://github.com/linkasu/linka.looks-electron/releases"),
    "type": ("напиши", "https://type.linka.su/"),
    "paperboard": ("Бумажная клавиатура", "https://play.google.com/store/apps/details"),
    "show": ("покажи", "https://play.google.com/store/apps/details"),
    "play": ("играй", "https://github.com/linkasu/linka.plays-windows-releases/releases/download/"),
    "gridmath": ("Столбик", "https://gridmath.linka.su/"),
}
ARTICLES = ("eye-tracker-assessment", "eye-tracker-basics")


class Node:
    def __init__(self, tag="", attrs=()):
        self.tag = tag
        self.attrs = dict(attrs)
        self.children = []

    def find(self, tag):
        result = []
        for child in self.children:
            if isinstance(child, Node):
                if child.tag == tag:
                    result.append(child)
                result.extend(child.find(tag))
        return result

    def text(self):
        if self.tag in {"script", "style", "template"}:
            return ""
        return " ".join(" ".join(
            child.text() if isinstance(child, Node) else child
            for child in self.children
        ).split())


class Page(HTMLParser):
    def __init__(self, html):
        super().__init__(convert_charrefs=True)
        self.root = Node()
        self.stack = [self.root]
        self.feed(html)
        self.close()

    def handle_starttag(self, tag, attrs):
        node = Node(tag, attrs)
        self.stack[-1].children.append(node)
        if tag not in VOID_TAGS:
            self.stack.append(node)

    def handle_startendtag(self, tag, attrs):
        self.handle_starttag(tag, attrs)
        if tag not in VOID_TAGS:
            self.handle_endtag(tag)

    def handle_endtag(self, tag):
        for index in range(len(self.stack) - 1, 0, -1):
            if self.stack[index].tag == tag:
                del self.stack[index:]
                break

    def handle_data(self, data):
        self.stack[-1].children.append(data)


def internal_target(href, page_url, allowed_hosts):
    url = urlsplit(urljoin(page_url, href))
    if url.scheme not in {"http", "https"} or url.hostname not in allowed_hosts:
        return None
    if url.username or url.password or url.query:
        return None
    return (url.path or "/", url.fragment)


def self_check():
    page = Page('<main id="main-content"><h1>Один <span>заголовок</span></h1>'
                '<br><a href="/programs/">Все <b>программы</b></a></main>')
    assert page.root.find("h1")[0].text() == "Один заголовок"
    assert page.root.find("main")[0].find("a")[0].text() == "Все программы"
    hosts = {"localhost", "nkolinka.ru"}
    assert internal_target("https://nkolinka.ru/programs/", "http://localhost:8000/", hosts) == ("/programs/", "")
    assert internal_target("/#consultations", "http://localhost:8000/", hosts) == ("/", "consultations")
    assert internal_target("https://evil.example/programs/", "http://localhost/", hosts) is None
    assert internal_target("https://nkolinka.ru.evil.example/programs/", "http://localhost/", hosts) is None


class Check:
    def __init__(self, base):
        self.base = base.rstrip("/")
        self.hosts = {urlsplit(base).hostname, "nkolinka.ru"}
        self.errors = []
        self.pages = {}
        self.count = 0

    def require(self, condition, path, message):
        self.count += 1
        if not condition:
            self.errors.append(f"{path}: {message}")

    def load(self, path):
        if path in self.pages:
            return self.pages[path]
        self.pages[path] = None
        try:
            request = Request(self.base + path, headers={"User-Agent": "Linka-public-navigation-test/1.0"})
            with urlopen(request, timeout=20) as response:
                final = urlsplit(response.url)
                if response.status != 200:
                    raise ValueError(f"HTTP {response.status}")
                if final.netloc != urlsplit(self.base).netloc or final.path != path:
                    raise ValueError("редирект за пределы проверяемого адреса")
                if response.headers.get_content_type() != "text/html":
                    raise ValueError("ответ не text/html")
                page = Page(response.read().decode(response.headers.get_content_charset() or "utf-8"))
        except (HTTPError, URLError, TimeoutError, OSError, UnicodeError, ValueError) as error:
            self.require(False, path, f"страница недоступна ({error})")
            return None
        self.pages[path] = page
        self.require(len(page.root.find("h1")) == 1, path, "ожидается ровно один H1")
        self.require(len(page.root.find("main")) == 1, path, "ожидается ровно один main")
        return page

    def links(self, node, path, target):
        return [
            link for link in node.find("a")
            if link.text() and internal_target(
                link.attrs.get("href", ""), self.base + path, self.hosts
            ) == target
        ]

    def link(self, node, path, target):
        self.require(bool(self.links(node, path, (target, ""))), path, f"нет подписанной ссылки на {target}")

    def external(self, node, path, target):
        self.require(any(
            link.text() and link.attrs.get("href") == target for link in node.find("a")
        ), path, f"нет подписанной ссылки на {target}")

    def run(self):
        home = self.load("/")
        if home:
            mains = home.root.find("main")
            self.require(len([main for main in mains if main.attrs.get("id") == "main-content"]) == 1,
                         "/", "нет единственного main#main-content")
            anchors = home.root.find("a")
            self.require(bool(anchors) and bool(anchors[0].text()) and internal_target(
                anchors[0].attrs.get("href", ""), self.base + "/", self.hosts
            ) == ("/", "main-content"), "/", "первая ссылка не пропускает меню к #main-content")
            navs = [
                nav for nav in home.root.find("nav")
                if "main-nav" in nav.attrs.get("class", "").split()
                or nav.attrs.get("aria-label") == "Главное меню"
            ]
            self.require(len(navs) == 1, "/", "нет единственного главного меню")
            if len(navs) == 1:
                links = navs[0].find("a")
                self.require(len(links) == 5, "/", f"в главном меню {len(links)} ссылок вместо 5")
                for label, target in MENU.items():
                    matched = self.links(navs[0], "/", target)
                    self.require(len(matched) == 1 and matched[0].text() == label,
                                 "/", f"меню: ожидается единственная ссылка «{label}» → {target[0]}#{target[1]}")
                self.require(not any(urlsplit(link.attrs.get("href", "")).path.lower().endswith(".pdf")
                                     for link in links), "/", "PDF в главном меню")
            footers = home.root.find("footer")
            self.require(len(footers) == 1, "/", "нет единственного подвала")
            if len(footers) == 1:
                for target in ("/contacts/", "/documents/", "/reports/",
                               "/requisites/", "/privacy-policy/", "/fundraising/"):
                    self.link(footers[0], "/", target)
                self.external(footers[0], "/", "mailto:feedback@linka.su")
            if len(mains) == 1:
                for target in ("/programs/", "/programs/type/", "/programs/show/",
                               "/programs/looks/", "/articles/", "/contacts/", "/donate/", "/fundraising/"):
                    self.link(mains[0], "/", target)
                sections = [
                    node for node in mains[0].find("section")
                    if node.attrs.get("id") == "consultations"
                ]
                self.require(len(sections) == 1, "/", "нет единственного раздела #consultations")
                if len(sections) == 1:
                    self.external(sections[0], "/", "https://crm.nkolinka.ru/apply")
                    self.require(not self.links(sections[0], "/", ("/donate/", "")),
                                 "/", "пожертвование предлагается внутри консультации")

        catalog = self.load("/programs/")
        for slug, (name, download) in PROGRAMS.items():
            path = f"/programs/{slug}/"
            if catalog:
                self.require(any(name.casefold() in link.text().casefold()
                                 for main in catalog.root.find("main")
                                 for link in self.links(main, "/programs/", (path, ""))),
                             "/programs/", f"нет ссылки с названием «{name}» на {path}")
            page = self.load(path)
            if not page:
                continue
            for main in page.root.find("main"):
                self.link(main, path, "/programs/")
                destinations = []
                for link in main.find("a"):
                    url = urlsplit(link.attrs.get("href", ""))
                    expected = urlsplit(download)
                    matches = url.hostname == expected.hostname and (
                         url.path == expected.path or (
                             slug == "play" and url.path.startswith(expected.path) and url.path.endswith(".exe")
                         ) or (
                            slug == "looks" and url.path == expected.path + "/latest"
                        )
                    ) and url.scheme == "https"
                    if matches and link.text():
                        destinations.append(link)
                self.require(bool(destinations), path, "нет подписанной ссылки на установку/загрузку")
                if slug == "type":
                    self.require(all("онлайн" not in link.text().casefold()
                                     and "браузер" not in link.text().casefold()
                                     for link in destinations),
                                 path, "type.linka.su ошибочно назван онлайн-версией")

        for path in ("/contacts/", "/articles/", "/requisites/", "/publications/",
                     "/about/", "/donate/"):
            page = self.load(path)
            if not page:
                continue
            for main in page.root.find("main"):
                if path in {"/contacts/", "/requisites/", "/donate/"}:
                    self.external(main, path, "tel:+79219208388")
                if path == "/contacts/":
                    self.external(main, path, "mailto:feedback@linka.su")
                    self.external(main, path, "https://crm.nkolinka.ru/apply")
                elif path == "/articles/":
                    self.require("материалы для переноса" not in main.text().casefold(),
                                 path, "опубликована внутренняя надпись «Материалы для переноса»")
                    self.link(main, path, "/publications/")
                    for slug in ARTICLES:
                        self.link(main, path, f"/articles/{slug}/")
                elif path == "/publications/":
                    self.link(main, path, "/articles/")
                elif path == "/requisites/":
                    self.link(main, path, "/donate/")
                    for field in ("Главный бухгалтер: Иван Александрович Бакаидов",
                                  "40703810512010872907", "044525360", "30101810445250000360",
                                  "40703810455710001327", "044030653", "30101810500000000653"):
                        self.require(field in main.text(), path, f"нет реквизита: {field}")
                elif path == "/about/":
                    for target in ("/documents/", "/reports/", "/contacts/"):
                        self.link(main, path, target)
                elif path == "/donate/":
                    self.require("возможности возврата" in main.text(), path, "нет порядка обращения при ошибочном платеже")
                    for target in ("/donation-offer/", "/donation-consent/", "/privacy-policy/"):
                        self.link(main, path, target)
        for slug in ARTICLES:
            self.load(f"/articles/{slug}/")


def main():
    if len(sys.argv) != 2:
        print("Usage: python3 -B tests/public-navigation.py BASE_URL", file=sys.stderr)
        return 2
    base = urlsplit(sys.argv[1])
    if (base.scheme not in {"http", "https"} or not base.netloc or base.username
            or base.password or base.path not in {"", "/"} or base.query or base.fragment):
        print("BASE_URL должен быть HTTP(S)-адресом корня сайта без credentials/query/fragment",
              file=sys.stderr)
        return 2
    self_check()
    check = Check(sys.argv[1])
    check.run()
    for error in check.errors:
        print(f"FAIL {error}")
    print(f"{'RED' if check.errors else 'OK'}: {len(check.pages)} страниц, "
          f"{check.count} проверок, {len(check.errors)} ошибок")
    return int(bool(check.errors))


if __name__ == "__main__":
    sys.exit(main())
