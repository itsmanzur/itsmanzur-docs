# Nirdeshio 1.3.0 release notes

`main` holds everything for this release: code, version numbers, changelog, translations template, and listing artwork. Do not bump the version again.

The version live on WordPress.org is 1.2.0. It already has WooCommerce product docs, and 1.3.0 keeps them.

## What is new since 1.2.0

- **Search:** partial words, typing mistakes, and every language.
- **AI answers:** optional, with the site's own provider. Off by default.
- **Reports:** views, searches, searches without results, and feedback.
- **Restricted projects** and a choice of roles that manage documentation.
- **Versions:** a version switcher for readers.
- **Moving in:** BetterDocs copy with redirects, and import of many Markdown files.
- **Elementor, WPML, and Polylang** support.
- **Security:** articles in draft projects and password-protected articles are no longer exposed.
- **WooCommerce:** the product "Documentation" tab follows restricted projects and updates at once.
- **Listing:** new icon, banner, and eight screenshots in `wporg-screenshots/`.

The full list for users is in the changelog in `readme.txt`. Use that text for the GitHub release.

The database is upgraded automatically on the first admin visit. Existing articles, settings, and product links are kept.

## 1. Test

```bash
git pull
npm ci
composer install
npm run build
composer test
composer test:integration   # needs a test database, see tests/README.md
```

Automated tests cover the database upgrade from every earlier version, and updating a site from the 1.2.0 zip to 1.3.0 has been tried once. These parts have **not** been tried with the real plugin or service, so check at least the first by hand:

- **WooCommerce:** link a product in the "WooCommerce products" panel of an article, then open the product page and look for the "Documentation" tab.
- Moving documentation from BetterDocs, weDocs, or EazyDocs.
- Elementor, WPML, and Polylang.
- AI answers with a paid provider (needs WordPress 7.0).

Also update a site from the live 1.2.0 to the new zip, and confirm that articles, settings, and product links are still there.

## 2. Build

```bash
npm run package              # itsmanzur-docs.zip
tools/build-release.sh       # the same package as itsmanzur-docs-1.3.0.zip
```

Do not zip the repository by hand: `build/` and `vendor/` are not in git. Never upload an older `itsmanzur-docs-1.2.0.zip` built from `main`; it lacks WooCommerce.

## 3. Publish

1. Copy the contents of the zip's `itsmanzur-docs/` folder to SVN `trunk/`, delete files that are no longer in it, and copy `trunk` to `tags/1.3.0`.
2. Update the listing images in SVN `assets/` as described in `wporg-screenshots/README.md`. The old PNG icons must be deleted there.
3. Tag the released commit on GitHub.
