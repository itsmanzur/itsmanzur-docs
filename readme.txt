=== Nirdeshio – Documentation, Knowledge Base & Help Center for WordPress ===
Contributors: itsmanzur
Tags: documentation, knowledge base, docs, help center, product docs
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 1.3.0
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product documentation, knowledge base, and help center for WordPress — fast, theme-independent, and easy to set up in 5 minutes.

== Description ==

**Nirdeshio** is a product documentation and knowledge base plugin built for WordPress. It helps software companies, plugin/theme developers, SaaS founders, WooCommerce sellers, and agencies publish beautiful, fast-loading documentation without slowing down their sites.

= Why Nirdeshio? =

Most documentation plugins load heavy JavaScript, conflict with popular themes, or require dozens of settings before your first article appears. Nirdeshio is different:

* **5-minute setup** — A built-in wizard creates your first documentation portal and publishes it before your coffee gets cold.
* **Zero theme conflict** — Every frontend element is scoped under `.itsdz-docs`, so Nirdeshio never leaks styles into your theme.
* **Ultra-light frontend** — Less than 30 KB of JavaScript (gzipped). The search modal loads on-demand only when the user opens it.
* **No jQuery** — Built with modern Vanilla TypeScript and React for the admin.
* **Works with page caching** — Views, searches, and feedback are counted from the browser, so cached pages count too.
* **Everything included** — There is no paid version and nothing is locked.

= Features =

* Documentation projects (knowledge bases) — no cap, create as many as you need
* Unlimited sections (3 levels deep), unlimited articles
* **Sections manager** — a dedicated screen to create, rename, re-nest, icon, and delete sections without touching individual articles
* Drag-and-drop article ordering
* Gutenberg block editor support + shortcodes
* **Instant search** — finds partial words, forgives typing mistakes, works in any language, and can be used entirely from the keyboard
* **AI answers (optional)** — readers ask a question and get a short answer with links to the articles it came from. Uses your own AI provider through the AI client in WordPress 7.0. Off until you turn it on
* **Versions** — label articles v1, v2 and readers get a version switcher. Older versions show a notice
* **Restricted projects** — open a project to everyone, signed-in users, or selected roles
* **Documentation managers** — let editors or other roles manage documentation without making them administrators
* **Reports** — most read articles, what readers search for, searches without results, and feedback comments
* **Move from another plugin** — copy projects, categories, tags, and order from BetterDocs, with redirects from the old article addresses
* **WooCommerce product docs** — link articles to products; linked products get a "Documentation" tab
* **Elementor widget** and content settings for **WPML** and **Polylang**
* Auto-generated table of contents, breadcrumbs, Previous / Next navigation
* Related articles
* Light / dark mode (respects system preference, user-toggleable)
* Print-friendly layout
* Mobile slide-out navigation
* "Was this helpful?" feedback, with an optional comment on what was missing
* Reading time estimate, author byline, and last-updated date
* Content freshness tracking — log a review date per article and spot stale docs at a glance
* **WordPress dashboard widget** — see draft, stale, and unsectioned article counts without leaving your Dashboard
* View counts per article
* Two layout modes: **canvas** (full-page, no theme header/footer) and **theme** (integrates with your active theme)
* Three template styles: **Clean**, **Modern**, **Compact**
* Custom brand color per knowledge base
* **Project logo and landing intro** — upload a logo and write a custom intro line for each knowledge base's homepage
* **Custom navigation styles** — choose Accordion, Rail, or Tree for how the sidebar organizes sections and articles
* **Header links** — add up to 4 custom links (e.g. "Contact support", "Changelog") to the documentation header
* **Custom CSS per project** — fine-tune the look of a specific knowledge base without a child theme
* Import / export (JSON)
* **Markdown import** — import many `.md` files or a whole folder at once. Folders become sections
* One-click sample content — publishes a complete demo knowledge base so you can see the result before writing anything, and removes it just as easily
* **Glossary** — define your product's terminology once; the first mention of each term in an article is highlighted with a tooltip definition, and the full list can be embedded anywhere
* Translation-ready, RTL support
* Article and breadcrumb structured data, compatible with Yoast SEO, Rank Math, and AIOSEO

= AI-Ready Documentation =

Assistants like ChatGPT, Claude and Perplexity increasingly read documentation on behalf of your users. Nirdeshio makes that work properly instead of leaving them to guess from rendered HTML.

* **`/llms.txt`** — an automatically generated, always up-to-date map of your documentation following the [llmstxt.org](https://llmstxt.org/) convention. One line per article with a short summary, grouped by project.
* **`/llms-full.txt`** — the same index plus the complete plain-text body of every article, for assistants that can ingest the whole corpus.
* **Copy as Markdown** — a button on every article that copies clean Markdown to the clipboard, ready to paste into an AI chat, an issue, or a pull request.

Only published articles in published projects are ever included. Both routes are cached and can be switched off with a single filter:

`add_filter( 'itsdz_llms_txt_enabled', '__return_false' );`

= Gutenberg Blocks =

* **Nirdeshio Search** — Embed a search box anywhere on your site. Submits to your KB page and auto-opens the search modal with the entered query pre-filled.
* **Nirdeshio Article List** — Display a linked list of articles from any KB. Ideal for sidebars, landing pages, or related-content widgets.
* **Nirdeshio Popular Articles** — Rank articles by view count or publish date. Great for "Top questions" sections on a support landing page.
* **Nirdeshio FAQ** — Build a collapsible question-and-answer list. Automatically outputs FAQPage structured data so your questions can appear directly in search results.
* **Nirdeshio Glossary** — Display every defined term with its definition, sorted alphabetically.
* **Nirdeshio Callout** — A coloured note, tip, warning, or danger box inside an article. Insert it from the block inserter while writing.

= Shortcodes =

* `[nirdeshio_docs]` — published documentation list (optional `kb_id`)
* `[nirdeshio_search kb_id="123"]` — search form for a specific KB
* `[nirdeshio_docs_list kb_id="123" limit="5" show_section="true"]` — article list
* `[nirdeshio_popular_docs kb_id="123" limit="5" order="popular"]` — most viewed (or `order="recent"`) articles
* `[nirdeshio_faq heading="Billing"]` — FAQ list; write one `Question | Answer` pair per line between the opening and closing tags
* `[nirdeshio_glossary heading="Glossary" show_aliases="true"]` — alphabetical list of every glossary term

Glossary auto-highlighting never touches links, headings or code samples, and can be switched off entirely:

`add_filter( 'itsdz_glossary_autolink', '__return_false' );`

= WooCommerce =

* In the article editor, the **WooCommerce products** panel lets you search for products and link them to the article.
* Linked products get a **Documentation** tab that lists those articles.
* Visitors only see articles they may read. Drafts and restricted projects stay hidden.
* Nothing loads unless WooCommerce is active.

= Privacy =

Nirdeshio sends nothing to external servers unless you turn on AI answers (see "External services").

What is stored in your own database:

* **Views** — a number per article and day. Nothing about the visitor.
* **Searches** — the words searched, the number of results, and the article opened, kept for 180 days. Nothing about the visitor.
* **Feedback** — the vote, an optional comment, and an irreversible hash of the IP address that prevents repeated votes. You can delete comments under Reports.

IP addresses are otherwise used only as short-lived hashes to limit repeated requests. Behind a CDN or proxy, use the `itsdz_client_ip` filter to provide the visitor's real address.

Setup analytics are **off by default**. If you check "Help improve Nirdeshio" in the wizard, a step number and time are stored in your own database. Nothing is sent to anyone.

When uninstalling, data is deleted only if you opt in to data removal in the plugin settings. By default, your content and settings are preserved.

= External services =

**AI answers** are off by default and need WordPress 7.0 or newer. They work only after an administrator connects an AI provider under Settings → Connectors and turns the feature on for a project.

When a reader then presses "Ask AI", their question and the text of the few articles that match it are sent to the provider you connected, to write the answer. Nothing is sent while typing. No name, email, or IP address of the reader is included. Nirdeshio never sees or stores your API key.

The provider's own terms and privacy policy apply, and it may charge you. For the providers WordPress lists by default:

* Anthropic: [terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)
* Google: [terms](https://ai.google.dev/gemini-api/terms), [privacy](https://policies.google.com/privacy)
* OpenAI: [terms](https://openai.com/policies/services-agreement/), [privacy](https://openai.com/policies/privacy-policy/)

= Source Code =

Source code and build instructions: https://github.com/itsmanzur/itsmanzur-docs/

== Installation ==

**Automatic installation (recommended)**

1. Log in to your WordPress admin panel and go to **Plugins → Add New**.
2. Search for **Nirdeshio**.
3. Click **Install Now**, then **Activate**.

**Manual installation**

1. Download the plugin ZIP from the WordPress.org plugin directory.
2. Go to **Plugins → Add New → Upload Plugin**.
3. Choose the ZIP file and click **Install Now**, then **Activate**.

**After activation**

1. Go to **Nirdeshio** in your admin sidebar.
2. The setup wizard offers a two-minute guided path. You can skip it at any time — it is never required.

== Frequently Asked Questions ==

= Will Nirdeshio conflict with my theme? =

No. Nirdeshio uses two layout modes. In **canvas mode** (the default), it renders a fully independent page that bypasses your theme entirely. In **theme mode**, it integrates with your theme's header and footer, and all CSS is scoped under `.itsdz-docs` so it cannot affect other parts of your site.

= Does Nirdeshio slow down my site? =

No — in fact, we designed Nirdeshio specifically to avoid the performance problems common in other documentation plugins:

* Assets load **only on documentation pages** (conditional enqueue).
* The search modal JavaScript is loaded **on-demand**, only when the user opens the search.
* Views are counted by a small background request after the page has loaded.
* The frontend bundle is under **30 KB gzipped**.

= How is Nirdeshio search different from the built-in WordPress search? =

Nirdeshio uses a dedicated search index table with MySQL **FULLTEXT** indexing. Your posts table is never scanned. When the exact words are not found, it also looks inside words and tries the closest spelling. Searches are cached in the object cache (Redis / Memcached if available, transients otherwise).

= Can I use Nirdeshio with the Classic Editor? =

Yes. `[nirdeshio_docs]`, `[nirdeshio_search]`, and `[nirdeshio_docs_list]` shortcodes work in any editor, widget, or page builder that supports shortcodes.

= Is Nirdeshio compatible with page caching plugins? =

Yes. The feedback ("Was this helpful?") system uses JavaScript + REST API instead of PHP sessions, so it works correctly behind WP Rocket, LiteSpeed Cache, W3 Total Cache, and similar caching plugins.

= Can I translate Nirdeshio? =

Yes. Nirdeshio is fully internationalized (i18n). All strings use the `itsmanzur-docs` text domain. Translations can be contributed on translate.wordpress.org.

= Does Nirdeshio work with RTL languages? =

Yes. The compiled CSS includes an automatically generated RTL stylesheet (`style-frontend-rtl.css`) loaded by WordPress when an RTL language is active.

= Is there a paid version? =

No. Every feature is included, and you can create as many knowledge bases, sections, and articles as you like.

= How do I move from BetterDocs? =

Go to **Nirdeshio → Import / Export** while the BetterDocs content is still in your database. Your original articles are copied, not changed, so you can compare before you deactivate anything. Once the old plugin is off, its article addresses redirect to the new ones.

= What do AI answers cost? =

Nirdeshio charges nothing. Your AI provider bills you for each new answer. You set the most new answers per day (100 by default) and may name a cheaper model. Repeated questions reuse the saved answer.

= Can AI answers reveal private articles? =

No. Only articles the reader could open anyway are used. Drafts, password-protected articles, and projects the reader has no access to are never sent.

= Where is my data stored? =

All data is stored in your WordPress database. Nirdeshio creates five custom tables: `{prefix}itsdz_search_index`, `{prefix}itsdz_search_log`, `{prefix}itsdz_feedback`, `{prefix}itsdz_views`, and `{prefix}itsdz_product_links` (which article is linked to which WooCommerce product). Articles and knowledge bases are stored as standard WordPress custom post types and can be exported like any other post type.

== Screenshots ==

1. Help center homepage — search box and section cards with icons.
2. Article page — sidebar navigation, table of contents, breadcrumbs, callouts, and glossary terms.
3. Instant search — opens with Ctrl+K and finds partial words as you type.
4. Dark mode — follows the visitor's system preference, with a manual toggle.
5. Documentation screen — drag-and-drop article ordering, status, views, and articles that need attention.
6. Reports — views, searches, searches that found nothing, and feedback.
7. Import and export — JSON backup, Markdown import, and moving from another plugin.
8. Setup wizard — create your first documentation project in a few guided steps.

== Changelog ==

= 1.3.0 =
**New**

* Search finds partial words, corrects typing mistakes, works in languages without spaces, and highlights the words in the opened article.
* Optional AI answers with links to their sources, using your own provider through WordPress 7.0.
* Reports: views over time, popular articles, searches with and without results, and feedback comments.
* Restricted projects for signed-in users or selected roles.
* Choose which roles may manage documentation.
* Version switcher for readers, with a default version and a notice on other versions.
* Copy documentation from BetterDocs, with redirects from the old addresses.
* Import many Markdown files or a folder at once, including tables and front matter.
* Drag sections into any order. Previous and Next follow the sidebar.
* Switch between projects from every Nirdeshio screen.
* Elementor widget, WPML and Polylang settings, and breadcrumb structured data.

**Security**

* Published articles inside a draft project are no longer readable through the WordPress REST API, site search, feeds, sitemaps, or oEmbed.
* Password-protected articles are no longer included in documentation search, `/llms.txt`, or `/llms-full.txt`.

**Fixes**

* Views are counted on cached pages, and simultaneous views are no longer lost.
* Backslashes in article and project text (code samples, Windows paths, PHP namespaces) are no longer removed when you save, change status, or import.
* Header link labels in Bengali and other non-Latin scripts, or with quotation marks, are saved correctly. Labels damaged by an earlier version need to be typed once more.
* Section and tag pages no longer return "not found".
* Saving Settings no longer changes your documentation URL. When you do change the URL base, old links redirect to the new address.
* The setup wizard works for a second project that reuses a section name.
* Reading time is correct in Bengali, Chinese, Japanese, and other scripts.
* Header links no longer cover the menu button on phones.
* Links and the active sidebar item are readable in dark mode, including with a custom brand color.
* The product "Documentation" tab updates at once when a link is removed.
* Products that share a name can be told apart when linking them to an article.
* Section icons are visible to logged-out visitors.
* Uninstalling with "Delete all data" now removes everything, on every site of a network.

= 1.2.0 =
**New: WooCommerce product documentation**

* Link articles to WooCommerce products from a sidebar panel in the article editor; linked products get a "Documentation" tab.
* Declares compatibility with WooCommerce High-Performance Order Storage.
* This feature previously lived in a separate add-on; it is now part of the plugin. Existing product links keep working.

= 1.1.1 =
**New: Onboarding wizard**

* Added a skippable first-run setup (welcome, first section, navigation style, shortcode placement). Skip is always available; the wizard never blocks the dashboard.
* Added `[nirdeshio_docs]` to embed a published documentation list, plus an optional “auto-create a page” action during setup.
* Settings includes **Re-run setup wizard**, which resets only the wizard UI — existing sections and articles stay.
* Optional, local-only setup analytics (step number + timestamp) when you explicitly opt in. Nothing is sent off-site.

= 1.1.0 =
**New: Sections manager**

* Added a dedicated Sections screen — create, rename, re-nest, set a Dashicon, and delete sections without opening an article.

**New: Markdown import**

* Import a `.md` file directly as a draft article from the Import / Export screen.

**New: Project appearance & navigation**

* Added Accordion, Rail, and Tree navigation styles — pick how the sidebar organizes sections and articles per project.
* Added per-project logo upload and a customizable landing-page intro line.
* Added optional header links (up to 4) for linking out to support, changelog, or any custom page.
* Added per-project custom CSS.
* Table of contents, feedback, related articles, and print button can each now be toggled on or off per project.

**New: WordPress dashboard widget**

* Added a dashboard widget showing draft, stale (90+ days unreviewed), and unsectioned article counts.

**Shortcode names changed (breaking)**

* All shortcodes were renamed to match the plugin's public name: `[doczur_search]` → `[nirdeshio_search]`, and similarly for `doczur_docs_list`, `doczur_popular_docs`, `doczur_faq`, and `doczur_glossary`. There is no backward-compatible alias — if you used the old shortcode names anywhere, update them after upgrading.

**Fixes**

* The article list REST endpoint now paginates correctly instead of silently truncating at 100 articles.
* Saving a custom URL slug base now reliably flushes rewrite rules so the new slug takes effect immediately.

= 1.0.0 =
**Editor**

* Article editing now happens entirely in the native WordPress block editor (Gutenberg) — no HTML tags are ever shown, and every core block (images, tables, lists) is available.
* Added a "Nirdeshio" panel to the block editor's sidebar for section, version, tags and the "Mark reviewed today" control — no separate metadata form.
* Added a "Nirdeshio Callout" block (Info / Tip / Warning / Danger) for coloured notes inside an article, insertable from the regular block inserter.
* The Documentation screen is now a lightweight tree: search, drag-and-drop ordering, bulk actions, and a "+ New" button that opens straight into the editor.

**AI-ready documentation**

* Added `/llms.txt`, an automatically generated map of your documentation following the llmstxt.org convention.
* Added `/llms-full.txt`, which also includes the full text of every published article.
* Added a "Copy as Markdown" button to every article.
* Both routes are cached, exclude unpublished content, and can be disabled with the `itsdz_llms_txt_enabled` filter.

**Glossary**

* Added a glossary: define a term once and the first mention in each article gains a tooltip definition.
* Alternative spellings are supported, so plurals and abbreviations match too.
* Auto-highlighting never alters links, headings, code samples or HTML attributes, and can be disabled with the `itsdz_glossary_autolink` filter.
* Added the `itsdz/glossary` block and `[nirdeshio_glossary]` shortcode.

**New blocks and shortcodes**

* `itsdz/faq` and `[nirdeshio_faq]` — collapsible question lists that also emit FAQPage structured data.
* `itsdz/popular-docs` and `[nirdeshio_popular_docs]` — rank articles by views or publish date.
* All blocks now ship an editor interface, so their settings can be configured from the block sidebar.

**Content maintenance**

* Articles can record a review date; anything unreviewed for 90 days is flagged in the article list.
* Added one-click sample content that publishes a complete demo knowledge base and removes it just as cleanly.
* Articles now display their author and, when set, the date they were last reviewed.

**UI polish**

* The KB landing page no longer shows a duplicate search box — the top navigation search is now hidden on the landing page in favour of the hero search, and stays visible on article pages.
* Section cards without a custom icon now show a monogram of the section name instead of a generic "§" placeholder.
* Improved field spacing and button contrast on the Glossary admin screen.

**Under the hood**

* Added a WordPress integration test suite alongside the existing unit tests.
* Added a small extension architecture: the `itsdz_services` filter lets an add-on register its own backend services, `itsdz_kb_overview_extra` lets one add data to the Documentation screen's overview panel, and `itsdz_is_pro_active()` is a simple informational check for "is an add-on active" — none of it is used by anything in this free plugin itself.

= 0.1.0 =
* Initial public release.
* Knowledge base and article custom post types with section, tag, and version taxonomies.
* Setup Wizard (5 steps), Documentation Tree Builder, Settings screen, Import/Export UI.
* Gutenberg block editor admin interface (React + TypeScript).
* Instant full-text search with MySQL FULLTEXT index.
* Auto table of contents, breadcrumbs, Previous/Next navigation, related articles.
* "Was this helpful?" feedback system.
* Buffered view counter (5-minute WP-Cron flush, Action Scheduler compatible).
* Dark mode, print layout, mobile slide-out navigation.
* `itsdz/search` and `itsdz/docs-list` Gutenberg blocks.
* `[nirdeshio_search]` and `[nirdeshio_docs_list]` shortcodes.
* Canvas and theme layout modes.
* Clean, Modern, and Compact template styles.
* Translation-ready with RTL support.
* REST API (`itsdz/v1`) for admin and public endpoints.

== Upgrade Notice ==

= 1.3.0 =
Security update: fixes unpublished and password-protected documentation being readable by visitors. Also adds better search, reports, restricted projects, versions, and optional AI answers.

= 1.1.1 =
Adds a skippable first-run setup wizard, the [nirdeshio_docs] shortcode, and an optional local-only setup analytics toggle. Existing documentation is not changed.

= 1.1.0 =
Shortcodes were renamed ([doczur_search] etc. → [nirdeshio_search] etc.) with no backward-compatible alias. If you used any Nirdeshio shortcode in a post or page, update it after upgrading.

= 0.1.0 =
First release — no upgrade steps required.
