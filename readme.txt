=== Applimade Availability Beacon ===
Contributors: applimade
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later

Displays fresh, public-safe assisted-living availability from the Applimade Growth Engine.

== Setup ==

1. Upload the `applimade-availability-beacon` folder to `wp-content/plugins/`.
2. Activate the plugin.
3. Open Settings > Applimade Availability.
4. Enter the Applimade API base URL, tenant ID, and approved tour phone number.
5. Add `[applimade_availability]` to the authorized availability/tour page.
6. Add `[applimade_availability_badge]` above or inside the authorized tour form for a compact availability signal.

The plugin hides bed counts when the API data is stale or unavailable. It never displays resident-identifying data.
