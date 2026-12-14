SOLAR GRID CRM + Newgen website

index.php = public website, login.php = staff login, website.php = website admin (user_id 1 only).

Install (XAMPP or cPanel, PHP 8+, MariaDB)
1. BACK UP your current folder and database.
2. Existing `store` database: import database/upgrade.sql only.
   Empty database: import database/store.sql only.
3. Set host, user, password and database name in php_action/db_connect.php.
4. Make the uploads/ folder writable. Enable the PHP gd and exif extensions so photos are resized.
5. Before going online, change the admin and user passwords (Setting page).

Admin branding: Setting page > Admin Branding changes the sidebar color, admin title and logo (saved in the site_settings table, no extra SQL needed).

Order fixes: run database/upgrade.sql again on an existing database (it is safe to repeat). See the change list in the reply that came with this zip.

## Website manager redesign
- `website.php` (admin > Website) now uses a card grid with a detail side panel for Packages, Installation Photos and Reviews. Styles are in `custom/css/website-admin.css`.
- **Content & Design** shows a live copy of the public site (`index.php?edit=1`, admin only, helper `includes/site_edit.php`). Click any text to edit it, click the logo to replace it; the settings panel mirrors every field. Nothing saves until you press Save Changes.
- Only the design changed: form field names, `do` actions and database queries are the same as before.
- Installation Photos: click a photo to edit its area, caption or picture (new `editphoto` action in `website.php`).
- **Page builder** (Website > Content & Design): drag sections to reorder (in the preview or the "Page layout" list), set alignment, padding, margin and background per section, hide sections, rename menu tabs, and add custom text / image sections (up to 12). About text and custom sections have a word-processor toolbar (font size, bold/italic/underline, color, highlight, alignment, lists, links). The layout is saved as JSON in `site_settings` key `layout` and cleaned on the server (`layout_clean`, `rich_clean` in `includes/site.php`). Until it is saved once the public site renders exactly as before.
- **Landing page redesign** (`index.php`, `custom/css/site.css`, `custom/img/hero-solar.svg`): sticky navy header with a hamburger menu, dusk-scene hero with brush-underlined headline, auto-scrolling photo strip (uses your installation and package photos), services, packages, installations, about, client experiences (featured result + reviews), contact banner, FAQ accordion and a multi-column footer. All text is editable in Website > Content & Design (Services and FAQ use one line per item: `Title | Description | Link text` and `Question | Answer`). Replace the placeholder featured quote/customer with real ones.

## Hero cover (image or video)
Website > Content & Design > **Hero background**: choose Default art, Image or Video and upload a cover
(JPG/PNG/WEBP up to 8 MB; MP4 H.264 or WEBM up to 60 MB). Videos autoplay muted and loop forever
(they are paused for visitors who prefer reduced motion). Adjust overlay darkness, focus (left/right, up/down),
hero height and overlay style; the live preview updates as you move the sliders. "Remove cover" restores the default art.
Upload limits were raised to 64 MB (`.user.ini` / `.htaccess`); if your host ignores these files, raise
`upload_max_filesize` and `post_max_size` in php.ini.

## Header
Desktop (wider than 960px): logo bar with the menu links in a second row, no hamburger. Tablet and phone keep the hamburger menu. A broken logo file now falls back to the sun icon.

## Form validation
Every form is now checked twice: in the browser (`custom/js/validate.js`, loaded on all admin pages, plus HTML rules on the public forms) and again on the server, which is what really protects the data.
- Shared server rules live at the bottom of `php_action/core.php` (`v_str`, `v_int`, `v_num`, `v_email`, `v_phone`, `v_username`, `v_password`, `v_in`, `v_image_upload`, `v_order_check`).
- Brands, categories, products, suppliers, users, passwords, orders, payments and stock now use prepared statements, required/length/number-range checks, duplicate-name checks and picture checks (real image, up to 5 MB).
- Clients and Expenses show the reason in a red banner when a save is refused. The website admin shows it in the usual flash message.
- Public Site Assessment and review forms: name, phone, bill, address and rating are checked in the browser and on the server.

## Solar Packages page (packages.php)
A separate client-side page at `packages.php` (also linked from the home page menu section, the footer and "See the full package guide"). It shares the header, footer, colors and fonts of the home page and shows the hero cover you set in Website > Content & Design.
- Cards come from Website > Packages (the nine packages are created by `database/upgrade.sql`), so price, bill range and equipment edits show up here automatically.
- Bill filter chips: All, Under ₱10k, ₱10k – ₱20k, ₱20k+.
- "Ask about this package" opens the Free Site Assessment form with that package selected; the form returns to this page afterwards. `packages.php?package=2` or `?package=Package+08` opens it directly.
- The battery add-on price on the banner is the "Add-on battery price" in Content & Design.
- Styles are in `custom/css/packages.css`.

## Separate pages (each with its own layout)
The client site is now seven pages: Home (`index.php`), Solar Packages (`packages.php`), Projects (`projects.php`), About (`about.php`), Reviews (`reviews.php`), FAQ (`faq.php`) and Service Areas (`areas.php`). Every page file only sets its page id and includes `includes/site_page.php`, the shared renderer (header, footer, inquiry form). Pages: Home = hero, photo strip, services, contact banner. All other pages = page header, their content, contact banner.
- **Admin:** Website > Content & Design has a page picker in the toolbar. Each page keeps its own section order, spacing, alignment, hidden sections and custom sections (stored as `layout` for Home and `layout_<page>` for the others). Clicking a menu link inside the preview also switches page. One Save Changes button saves every page.
- **Page header** panel: eyebrow, title, highlighted words and subtitle of the selected page. **Menu & pages** panel: show/hide each page in the menu and rename the menu labels. **Service areas list** panel: the cards on the Service Areas page.
- Layouts saved before this update only applied to the old one-page site: Home keeps its spacing and alignment for the hero, photo strip, services and contact banner; other old sections start from the new defaults, and the formatted About text should be re-entered on the About page.
