=== OpenVault Add-on Guard for WPML ===
Contributors: openvault
Tags: wpml, multilingual, translation, monitoring, string translation
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Warns you when WPML silently stops loading String Translation, WooCommerce Multilingual or another add-on because their versions no longer match.

== Description ==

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
* once a day;
* whenever the String Translation stand-in shows up, which also catches changes made by
  FTP or by restoring a backup.

If something is off you get a notice in the dashboard and an email with what is not loading
and which version it needs. The email repeats once a day while it stays broken and once more
when it is fixed. Tools > WPML Add-on Guard shows the status, the installed WPML plugins and
a "Check now" button.

The plugin makes no external requests and adds nothing to the front end. It does not need a
WPML licence and does not change any WPML setting.

== Frequently Asked Questions ==

= Does it update WPML for me? =

No. It tells you exactly which add-on to update and to which version.

= Can I turn it off? =

Deactivate it, or add `define( 'OPENVAULT_WPML_GUARD', false );` to wp-config.php.

== Changelog ==

= 1.0.0 =
* First release.
