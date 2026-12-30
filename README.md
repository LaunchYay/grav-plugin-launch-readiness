# Launch Readiness for Grav

Checks your Grav site before you launch it, from the command line. It looks for what is easy to forget on the day itself and changes nothing.

```sh
bin/plugin launch-readiness check
```

```
  MEND  site author: still 'Joe Bloggs' or joe@example.com
          user/config/site.yaml
  MEND  starter content: pages that came with Grav
          /typography
  MEND  unfinished words: words from a template or a note
          /about (lorem ipsum)
  MEND  links: to pages or files that aren't there
          / -> /pricing-old
          /docs -> /files/guide.pdf
  LOOK  not published: visitors get no page here. Should one go live with the launch?
          /blog/we-are-open
  OK    titles: every page has one

  4 to mend before you launch.
```

`MEND` hurts a launch, `LOOK` needs your judgment, `OK` is fine.

## What it looks at

**In your site**, without a single request to anywhere:

- title, description and author in `site.yaml` that are still Grav's own
- the full error page with your code, the debugger, a cache that is off
- the Home and Typography pages that came with Grav
- words left from a template, such as "lorem ipsum" (your own list if you like; code samples don't count)
- links to pages, drafts or files that aren't there. It knows your folders, aliases, redirects and languages
- pages without a title or a description, and pages with the same title
- pages with `noindex`, pages that aren't published, empty pages

**From outside**, when you give the address:

```sh
bin/plugin launch-readiness check https://example.com
```

- does the home page open, or does it still lead to the admin because nobody has made an account
- does it, a header or `robots.txt` keep search engines away
- does the share picture open, with a full address
- can anybody read `/user/config/site.yaml`, `/logs/grav.log` and the like. That happens when the web server lacks the rules that come with Grav

## Options

- `--all` names every page. Without it you see the first ten of each line.
- `--json` gives the same as data.
- It ends with 0 when there is nothing to mend and with 1 when there is, so a deploy can stop on it.

## Install

Download the [latest release](https://github.com/LaunchYay/grav-plugin-launch-readiness/releases), unzip it in `user/plugins` and name the folder `launch-readiness`. Or with git, from the folder of your site:

```sh
git clone https://github.com/LaunchYay/grav-plugin-launch-readiness user/plugins/launch-readiness
```

It needs Grav 1.7.24 or newer, or Grav 2, and nothing else. Nothing of it runs while visitors read your site.

## Settings

Copy `user/plugins/launch-readiness/launch-readiness.yaml` to `user/config/plugins/launch-readiness.yaml`:

```yaml
enabled: true
words:            # a page that still has one of these is named
  - lorem ipsum
  - 'todo:'
ignore:           # routes to leave out, with the pages below them
  - /drafts
```

## What it can't see

Links that a theme or a script builds, and the pages of plugins that keep their address in an unusual setting, may be judged wrongly. Put such a page in `ignore`.

## What it sends

Without an address: nothing. With one: plain requests to that site and to its share picture, wherever that stands. Nobody else gets anything, LaunchYay neither.

---

Made by [LaunchYay](https://launchyay.com), a launch platform where founders launch their products together every Tuesday. The check is for a launch anywhere, and for a site that launches nothing. For a site that isn't made with Grav there is [launch-readiness](https://github.com/LaunchYay/launch-readiness), one Python file. MIT licence.
