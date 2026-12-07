![OpenVault Add-on Guard for WPML](.github/assets/banner.png)

# OpenVault Add-on Guard for WPML

![Version](https://img.shields.io/badge/version-1.1.0-c8ff3e) ![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-21759b) ![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4) ![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

Emails you when your site stops showing translated: WPML or an add-on deactivated or silently not loading, fatal errors, one language left.

**[Download the free plugin](https://openvault.pro/plugins/openvault-addon-guard-for-wpml?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml)** · [Plugin page and docs](https://openvault.pro/plugins/openvault-addon-guard-for-wpml?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml) · [All OpenVault plugins](https://openvault.pro/plugins?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml)

## Description

Every WPML plugin ships a `wpml-dependencies.json` file with the minimum versions it needs
from the others. Since WPML 5.4, when an add-on such as String Translation, WooCommerce
Multilingual or ACFML is below the version the core asks for, WPML unhooks it and puts a
stand-in in its place. The add-on still shows as active in the plugins list, nothing is
written to the error log, and every string translated with it appears in the original
language: cookie banners, theme texts, titles, product attributes.

This usually happens after updating the WPML core on its own, or when the add-ons come from
a different source than the core.

Add-on Guard reads those dependency files, compares them with the versions you have
installed and active, and also detects WPML's String Translation stand-in. It checks:

* 90 seconds after any plugin update, activation, deactivation or deletion (through
  WP-Cron, so it never slows the update down);
* every hour;
* whenever the String Translation stand-in shows up, which also catches changes made by
  FTP or by restoring a backup.

It also watches the translation plugins themselves (WPML and its add-ons, Polylang,
Polylang for WooCommerce, TranslatePress, Weglot and GTranslate) and emails you:

* at once when one is deactivated, with the user who did it (several in one go arrive in a
  single email);
* when one disappears without being deactivated (deleted by FTP, a restored backup);
* when one shows as active but has not loaded (a broken update, incompatible versions);
* when the site goes from two or more languages to one;
* when a file of one of them throws a fatal error (at most one email an hour per plugin).

The first check only records what loads and how many languages there are, so it never
alerts about the state the site was already in.

If something is off you get a notice in the dashboard and an email with what is not loading
and which version it needs. The email repeats once a day while it stays broken and once more
when it is fixed. Tools > WPML Add-on Guard shows the status, the installed WPML plugins and
a "Check now" button.

The plugin makes no external requests and adds nothing to the front end. It does not need a
WPML licence and does not change any WPML setting.

## FAQ

### Does it update WPML for me?

No. It tells you exactly which add-on to update and to which version.

### Can I turn it off?

Deactivate it, or add `define( 'OPENVAULT_WPML_GUARD', false );` to wp-config.php.

## More from OpenVault

- **[OpenVault Pro](https://openvault.pro/pricing?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml)**: every plugin in the catalogue, updated from your WordPress dashboard.
- **[AI Alt Text & Image Renamer](https://openvault.pro/plugins/openvault-ai-image-renamer?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml)**: alt text and SEO filenames for your media library, written by a vision model (OpenAI, Anthropic or Gemini). Free + Pro.
- **[AI Translator for WPML](https://openvault.pro/plugins/openvault-ai-translator-for-wpml?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml)**: translate your WordPress site with AI through WPML, with translation memory and cost per language.

Also on wordpress.org: [Cloudflare Turnstile for Elementor Forms](https://wordpress.org/plugins/openvault-human-check-for-elementor-forms/), [reCAPTCHA for Elementor Forms](https://wordpress.org/plugins/openvault-spam-shield-with-recaptcha-for-elementor/), [Mega Menu for Elementor](https://wordpress.org/plugins/openvault-mega-menu-for-elementor/), [Icon Button for Elementor](https://wordpress.org/plugins/openvault-icon-button-for-elementor/), [Mobile Carousel for Elementor](https://wordpress.org/plugins/openvault-mobile-carousel-for-elementor/).

All our wordpress.org plugins: [profiles.wordpress.org/openvault](https://profiles.wordpress.org/openvault/).

The changelog is in [readme.txt](readme.txt). Issues and pull requests are welcome.

Made by [OpenVault](https://openvault.pro?utm_source=github&utm_medium=readme&utm_campaign=openvault-addon-guard-for-wpml). Not affiliated with WordPress, Elementor or WPML; their names are trademarks of their owners.
