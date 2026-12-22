# Brand assets — Conflict Detective

The mark is a lens over a grid of plugin tiles in which exactly one tile lights up amber: *which plugin broke my site?* Every brand image is drawn from the SVG sources in `svg/`.

| File | Use |
|------|-----|
| `svg/mark.svg` | Mark for dark grounds (white lens, blue tiles, amber culprit) |
| `svg/mark-on-light.svg` | Mark for light grounds (navy lens, WP-blue tiles, amber culprit) — also the plugin's page-title mark |
| `svg/menu-icon.svg` | Single-colour 20×20 admin-menu icon (WordPress recolours it); embedded in `Dashboard::MENU_ICON` |
| `svg/icon.svg` | WordPress.org plugin icon (256 and 128) |
| `svg/banner.svg` | WordPress.org banner (1544×500 and 772×250) |
| `svg/logo-horizontal.svg`, `svg/logo-horizontal-dark.svg` | Mark + name lockups (README, docs, social) |

Run `brand/build.sh` after editing a source. It writes the WordPress.org PNGs to `.wordpress-org/` (deployed to SVN with the next release) and the lockups to `brand/png/`.

Rules: never redraw or recolour the mark beyond the two versions; exactly one amber tile; keep clear space of one tile width around the mark; the banner carries no version number so it never goes out of date. Full guidelines: the brand manual (design system “Tahhan Conflict Detective”).

## Screenshots

`brand/screenshots/run.sh` starts WordPress (Playground) with fictional demo plugins, errors, history and agency sites (`seed.php`), and captures the nine WordPress.org screenshots at 1280×800 with headless Chrome (`shoot.mjs`, `steps.json`). The order matches `== Screenshots ==` in `readme.txt`.
