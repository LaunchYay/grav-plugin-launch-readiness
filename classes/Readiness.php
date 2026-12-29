<?php

namespace Grav\Plugin\LaunchReadiness;

use Grav\Common\Grav;
use Grav\Common\HTTP\Client;
use Grav\Common\Page\Interfaces\PageInterface;

/**
 * Looks at the site's settings and pages, and on request at the live address.
 * It only reads. Without an address nothing leaves the machine.
 */
class Readiness
{
    const MEND = 'mend';
    const LOOK = 'look';
    const OK = 'ok';

    /** @var Grav */
    private $grav;
    /** @var array */
    private $options;
    /** @var array */
    private $found = [];
    /** @var string where the last answer came from, after redirects */
    private $at = '';

    public function __construct(Grav $grav, array $options = [])
    {
        $this->grav = $grav;
        $this->options = $options + ['words' => [], 'ignore' => []];
    }

    /**
     * @param string|null $url
     * @return array[] each with level, check, found and where (a list)
     */
    public function run($url = null): array
    {
        $this->found = [];
        $this->settings();
        $this->pages();
        if ($url) {
            $this->live(rtrim($url, '/'));
        }

        return $this->found;
    }

    private function say(string $level, string $check, string $found, array $where = []): void
    {
        $this->found[] = ['level' => $level, 'check' => $check, 'found' => $found, 'where' => array_values($where)];
    }

    /** Say $bad with its places, or OK when there are none. */
    private function places(array $where, string $level, string $check, string $bad, string $good): void
    {
        $where ? $this->say($level, $check, $bad, $where) : $this->say(self::OK, $check, $good);
    }

    private function settings(): void
    {
        $config = $this->grav['config'];

        $title = trim((string)$config->get('site.title'));
        $title === '' || $title === 'Grav'
            ? $this->say(self::MEND, 'site title', $title === '' ? 'empty' : "still 'Grav'", ['user/config/site.yaml'])
            : $this->say(self::OK, 'site title', $title);

        $description = trim((string)$config->get('site.metadata.description'));
        if ($description === '') {
            $this->say(self::LOOK, 'site description', 'none, so pages without their own have nothing to show', ['user/config/site.yaml']);
        } elseif (stripos($description, 'Grav is an easy to use') === 0) {
            $this->say(self::MEND, 'site description', "still Grav's own", ['user/config/site.yaml']);
        } else {
            $this->say(self::OK, 'site description', $description);
        }

        if ($config->get('site.author.name') === 'Joe Bloggs' || $config->get('site.author.email') === 'joe@example.com') {
            $this->say(self::MEND, 'site author', "still 'Joe Bloggs' or joe@example.com", ['user/config/site.yaml']);
        }

        $display = $config->get('system.errors.display');
        $display === true || (is_numeric($display) && (int)$display === 1)
            ? $this->say(self::MEND, 'errors', 'visitors see the full error page with your code (errors.display)', ['user/config/system.yaml'])
            : $this->say(self::OK, 'errors', 'visitors see no code');

        if ($config->get('system.debugger.enabled')) {
            $this->say(self::MEND, 'debugger', 'on', ['user/config/system.yaml']);
        }
        if (!$config->get('system.cache.enabled')) {
            $this->say(self::LOOK, 'cache', 'off, so every page is built anew for each visitor', ['user/config/system.yaml']);
        }
    }

    private function ignored(string $route): bool
    {
        foreach ((array)$this->options['ignore'] as $skip) {
            $skip = is_string($skip) ? '/' . trim($skip, '/ ') : '';
            if (strlen($skip) > 1 && ($route === $skip || strpos($route, $skip . '/') === 0)) {
                return true;
            }
        }

        return false;
    }

    private function pages(): void
    {
        $starter = $untitled = $bare = $empty = $words = $hidden = $noindex = $links = $broken = $titles = [];
        $count = 0;

        $all = $this->grav['pages']->instances();
        usort($all, static function ($a, $b) {
            return strcmp((string)$a->route(), (string)$b->route());
        });
        foreach ($all as $page) {
            if (!$page instanceof PageInterface || !$page->exists() || !$page->route() || $page->isModule()) {
                continue;
            }
            $route = $page->route();
            if (!$page->isPage() || $this->ignored($route)) {
                continue;
            }
            if (!$page->published()) {
                $hidden[] = $route;
                continue;
            }
            if (!$page->routable()) {
                continue;
            }
            $count++;
            $header = $page->header();
            $raw = (string)$page->rawMarkdown();

            if (strpos($raw, 'Say Hello to Grav') !== false || ($page->slug() === 'typography' && strpos($raw, 'Quark') !== false)) {
                $starter[] = $route;
                continue;
            }
            $title = isset($header->title) && is_scalar($header->title) ? trim((string)$header->title) : '';
            if ($title === '') {
                $untitled[] = $route;
            } else {
                $titles[mb_strtolower($title)][] = $route;
            }

            $metadata = isset($header->metadata) ? (array)$header->metadata : [];
            $description = $metadata['description'] ?? '';
            if (!is_scalar($description) || trim((string)$description) === '') {
                $bare[] = $route;
            }
            $robots = $metadata['robots'] ?? '';
            $robots = is_scalar($robots) ? (string)$robots : json_encode($robots);
            if (stripos($robots, 'noindex') !== false || stripos($robots, 'none') !== false) {
                $noindex[] = $route;
            }

            // Code samples may hold anything, so they don't count.
            $prose = preg_replace(['/```.*?```/s', '/~~~.*?~~~/s', '/`[^`\n]*`/'], ' ', $raw);
            foreach ((array)$this->options['words'] as $word) {
                if (is_string($word) && trim($word) !== '' && mb_stripos((string)$prose, trim($word)) !== false) {
                    $words[] = $route . ' (' . trim($word) . ')';
                    break;
                }
            }

            if (isset($header->redirect) || isset($header->external_url)) {
                continue;
            }
            try {
                $html = (string)$page->content();
            } catch (\Throwable $e) {
                $broken[] = $route . ' (' . $e->getMessage() . ')';
                continue;
            }
            if (trim($raw) === '' && trim(strip_tags($html, '<img><video><iframe><form>')) === ''
                && $page->template() === 'default' && !count($page->children())) {
                $empty[] = $route;
            }
            foreach ($this->dead($html, $page) as $link) {
                $links[] = $route . ' -> ' . $link;
            }
        }

        $count ? $this->say(self::OK, 'pages', $count . ' that visitors can open') : $this->say(self::MEND, 'pages', 'none that visitors can open');
        $this->places($starter, self::MEND, 'starter content', 'pages that came with Grav', 'none left');
        $this->places($words, self::MEND, 'unfinished words', 'words from a template or a note', 'none');
        $this->places($links, self::MEND, 'links', "to pages or files that aren't there", 'every link inside the site leads somewhere');
        if ($broken) {
            $this->say(self::LOOK, 'content', "couldn't be built from the command line, open these yourself", $broken);
        }
        if ($count > count($starter)) {
            $this->places($untitled, self::MEND, 'titles', 'pages without a title', 'every page has one');
            $this->places($bare, self::LOOK, 'descriptions', 'pages without their own, they show the one of the site', 'every page has its own');
        }
        $same = array_filter($titles, static function ($routes) {
            return count($routes) > 1;
        });
        if ($same) {
            $this->say(self::LOOK, 'same title', 'pages that nobody can tell apart in a search result', array_map(static function ($routes) {
                return implode(' and ', $routes);
            }, $same));
        }
        if ($empty) {
            $this->say(self::LOOK, 'empty pages', 'nothing on them', $empty);
        }
        if ($noindex) {
            $this->say(self::LOOK, 'noindex', 'pages that ask search engines to stay away. Is that still meant?', $noindex);
        }
        if ($hidden) {
            $this->say(self::LOOK, 'not published', 'visitors get no page here. Should one go live with the launch?', $hidden);
        }
    }

    /**
     * Links inside the site that lead to nothing.
     *
     * @return string[]
     */
    private function dead(string $html, PageInterface $page): array
    {
        if (!preg_match_all('/<a\b[^>]*?\shref=(["\'])(.*?)\1/is', $html, $all)) {
            return [];
        }
        $dead = [];
        $base = rtrim((string)$this->grav['base_url_relative'], '/');
        $root = rtrim((string)$this->grav['uri']->rootUrl(true), '/');
        foreach (array_unique($all[2]) as $link) {
            $path = html_entity_decode(trim($link), ENT_QUOTES);
            if ($root !== '' && strpos($path, $root . '/') === 0) {
                $path = substr($path, strlen($root));
            } elseif ($base !== '' && strpos($path, $base . '/') === 0) {
                $path = substr($path, strlen($base));
            }
            // Other sites, mail, anchors and links that Twig or scripts fill in are not ours to judge.
            if ($path === '' || $path[0] !== '/' || strpos($path, '//') === 0 || strpos($path, '{') !== false) {
                continue;
            }
            $path = rawurldecode((string)preg_replace('/[?#].*$/s', '', $path));
            if ($path === '' || $path === '/' || $this->leads($path)) {
                continue;
            }
            $dead[] = $path;
        }

        return $dead;
    }

    private function leads(string $path): bool
    {
        if (strpos($path, '..') === false && file_exists(GRAV_ROOT . $path)) {
            return true;
        }
        $language = $this->grav['language'];
        if ($language->enabled() && preg_match('#^/([a-z]{2,3}(?:-[A-Za-z]{2,4})?)(/.*)?$#', $path, $m) && in_array($m[1], $language->getLanguages(), true)) {
            $path = $m[2] ?? '/';
        }
        $path = rtrim((string)preg_replace('#/[^/:]+:[^/]*#', '', $path), '/') ?: '/';
        if ($path === '/') {
            return true;
        }
        $config = $this->grav['config'];
        foreach (['site.redirects', 'site.routes'] as $key) {
            foreach (array_keys((array)$config->get($key)) as $pattern) {
                if ($pattern === $path || @preg_match('#^' . str_replace('#', '\#', ltrim((string)$pattern, '^')) . '#', $path)) {
                    return true;
                }
            }
        }
        // Pages that a plugin makes, such as /login or a feed, are only known on the live site.
        foreach ((array)$config->get('plugins') as $plugin) {
            foreach (is_array($plugin) ? $plugin : [] as $key => $value) {
                if (is_string($value) && strpos((string)$key, 'route') === 0 && '/' . trim($value, '/') === $path) {
                    return true;
                }
            }
        }
        foreach ([$path, preg_replace('/\.(html|json|rss|atom|xml|txt)$/', '', $path)] as $route) {
            $page = $this->grav['pages']->find($route, true);
            if ($page && $page->published() && $page->routable()) {
                return true;
            }
        }

        return false;
    }

    /** What a stranger gets at the live address. */
    private function live(string $url): void
    {
        list($status, $headers, $html) = $this->get($url . '/');
        if ($status !== 200) {
            $this->say(self::MEND, 'live address', $status ? 'answers ' . $status : 'gives no answer: ' . $html, [$url]);

            return;
        }
        if (preg_match('#/admin/?([?\#].*)?$#', $this->at)) {
            $this->say(self::MEND, 'live address', 'leads to the admin: no account is made yet, and whoever comes first can make it', [$this->at]);

            return;
        }
        $this->say(self::OK, 'live address', 'opens', [$url]);
        $head = (string)preg_replace('/<!--.*?-->/s', '', $html);

        $robots = $this->meta($head, 'robots') . ' ' . implode(' ', $headers['x-robots-tag'] ?? []);
        stripos($robots, 'noindex') !== false
            ? $this->say(self::MEND, 'live noindex', 'the home page asks search engines to stay away')
            : $this->say(self::OK, 'live noindex', 'search engines may list the home page');

        list($status, , $txt) = $this->get($url . '/robots.txt');
        if ($status === 200 && preg_match('/^user-agent:\s*\*\s*$(?:\R(?!user-agent).*)*?\R\s*disallow:\s*\/\s*$/im', $txt)) {
            $this->say(self::MEND, 'live robots.txt', 'shuts out every search engine');
        }

        $picture = $this->meta($head, 'og:image') ?: $this->meta($head, 'twitter:image');
        if ($picture === '') {
            $this->say(self::LOOK, 'live share picture', 'none (og:image), so a shared link shows no picture');
        } elseif (!preg_match('#^https?://#i', $picture)) {
            $this->say(self::MEND, 'live share picture', 'its address has no https:// in front, most apps then show nothing', [$picture]);
        } else {
            list($status) = $this->get($picture);
            $this->say($status === 200 ? self::OK : self::MEND, 'live share picture', $status === 200 ? 'opens' : 'answers ' . $status, [$picture]);
        }

        // Grav's own files. The rules that come with Grav for Apache and nginx keep these shut.
        $open = [];
        foreach (['/user/config/site.yaml', '/user/config/system.yaml', '/logs/grav.log', '/composer.lock', '/system/blueprints/config/system.yaml'] as $file) {
            list($status, , $body) = $this->get($url . $file);
            if ($status === 200 && !preg_match('/<html|<!doctype/i', substr($body, 0, 2000))) {
                $open[] = $file;
            }
        }
        $this->places($open, self::MEND, 'live files', "files of Grav that anybody can read, look at your server's rules", 'settings and logs are shut');
    }

    private function meta(string $html, string $name): string
    {
        preg_match_all('/<meta\b[^>]*>/i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/\s(?:name|property)\s*=\s*(["\']?)' . preg_quote($name, '/') . '\1(?=[\s\/>])/i', $tag)
                && preg_match('/\scontent\s*=\s*(["\'])(.*?)\1/is', $tag, $m)) {
                return trim(html_entity_decode($m[2], ENT_QUOTES));
            }
        }

        return '';
    }

    /** @return array status (0: no answer), headers, body */
    private function get(string $url): array
    {
        try {
            $answer = Client::getClient([], 5)->request('GET', $url, ['timeout' => 15, 'max_redirects' => 5]);

            $status = $answer->getStatusCode();
            $this->at = (string)$answer->getInfo('url');

            return [$status, $answer->getHeaders(false), $answer->getContent(false)];
        } catch (\Throwable $e) {
            return [0, [], $e->getMessage()];
        }
    }
}
