# Website widget and WordPress plugin (Sprint 13.4)

Agencies set these up under Storefront, Your website (`/agency/website`).

## Widget

- The script is built by `vite build -c vite.widget.config.js` (part of `npm run build`) to
  `public/widget/v1/soldly.js`: about 11 KB, under 5 KB compressed. It has no framework, renders
  in a Shadow DOM and uses the brand kit's colour and font.
- Embed snippet: `<div data-soldly-widget="listings|rent|sold|listing" data-key="pk_live_…"
  [data-listing="ID"]></div>` plus the script tag. `?soldly_listing=ID` on the page opens that
  listing, so listings can be shared.
- Its API is `/api/widget/v1/*`. `WidgetAccess` checks the publishable key against the browser's
  `Origin`, which must be one of the key's domains (`www.` is included and `*.` matches every
  subdomain), and sends CORS headers for that site only. `config/cors.php` leaves the widget out
  of the open API CORS on purpose.
- Enquiries and bookings go through the same steps as the storefront's forms: the inbox, spam
  checks (honeypot and Turnstile) and notifications. Enquiries are recorded as source `widget`
  with the site's name. Marketing consent is recorded with the exact words the widget showed.

## WordPress plugin

- The source is in `integrations/wordpress/soldly-listings` (GPL-2.0-or-later, PHP 8.1+,
  WordPress 6.4+). Agencies download it as a zip from the Your website page. It is to be
  submitted to the WordPress.org directory (decision 8).
- The key is `wp_<client id>.<secret>`, an API v2 client named "WordPress site" with the
  scopes in `WidgetKeys::WORDPRESS_SCOPES`.
- On Connect, the plugin registers its webhook address with `POST /api/v2/webhooks`, reads the
  main address with `GET /api/v2/site`, and syncs every listing into the `soldly_listing` post
  type. Webhooks update a listing within seconds, and an hourly full sync catches anything
  missed.
- Each listing page carries `RealEstateListing` structured data. The canonical link points to
  the Soldly page unless the agency made its website the main site. In that case the
  storefront's canonical points to `storefronts.website_listing_url`.
- Tests: `tests/WordPress` runs the plugin's own logic against small WordPress stand-ins in the
  main suite. Before the directory submission, test it on a real WordPress site as well.
