=== AR for WooCommerce – Augmented Reality & 3D Product Viewer for Art (ArtInAR) ===
Contributors: roesware
Tags: augmented reality, woocommerce, wall art, 3d product viewer, view in room
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.23
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let buyers see paintings, prints and photos on their own wall in AR, at true scale. No app needed. Free for 3 artworks.

== Description ==

**Your customer points their phone at the wall, and your painting hangs there at its real size.** ArtInAR adds a "View on your wall" button to your WooCommerce product pages. One tap opens real augmented reality on the visitor's phone, right in the browser, with no app to install.

**Free for 3 artworks. No account, no credit card, no time limit.** Activate the plugin, approve the connection once, and your artwork appears in AR. Paid plans only start when you want AR on more of your catalogue.

= The problem it solves =

"Will it fit above my sofa?" "Is 80 cm too big for this wall?" Buyers of art online hesitate over size and atmosphere more than anything else, and a product photo can't answer that. Some of them email you to ask. Most just leave, and a few buy and send it back.

ArtInAR answers the question before they ask it. The artwork appears on their own wall, at true scale, with the depth and shadow of a real canvas. They can walk up to it, step back and look at it from the side.

= Real AR, not a photo mockup =

Many "view on wall" tools paste a flat image onto a photo of a room. ArtInAR builds a real 3D model of every artwork and places it in the live camera view:

* **True scale.** The size comes from the dimensions of your WooCommerce product, so 80 × 60 cm looks like 80 × 60 cm.
* **A real canvas.** Your 2D image becomes a 3D canvas with depth, edges and a shadow on the wall. From the side it looks like an object, not a sticker.
* **Native AR on the phone.** AR Quick Look on iPhone and iPad, Scene Viewer on Android. These are the AR viewers built into the phone itself, so placement is stable and the result looks sharp.
* **No 3D skills needed.** The conversion is fully automatic. You upload a photo of the work, as you already do.

= How it works =

1. Install and activate the plugin. The setup wizard opens by itself.
2. Tick the product categories that hold your artwork and approve the connection on WooCommerce's own approval screen.
3. ArtInAR turns each artwork photo into a 3D model. The AR column in your Products list shows the progress.
4. A "View on your wall" button appears on every product whose model is ready.
5. On a phone, the visitor taps the button and sees the work on their wall. On a computer, they scan the QR code and continue on their phone.

New products and changed photos are picked up automatically.

= Who it is for =

* **Artists** selling originals or prints from their own WooCommerce shop
* **Galleries and art dealers** with a larger collection online
* **Art lending and rental services**, where customers choose for a specific wall
* **Photographers and print shops** selling canvas prints, posters and wall art
* **Canvas and wall-decoration stores** that sell framed or stretched work

= See it live =

ArtInAR runs on real art shops, including [Amersfoort Art](https://amersfoortart.nl) (art lending and gallery) and [Center Art](https://centerart.nl) (exclusive art collections). Open a product page on your phone and tap the AR button.

= Features =

**For your customers**

* "View on your wall" button on the product page, in the visitor's own language
* Native AR in the mobile browser on iPhone, iPad and Android, with no app
* A short guided preview page that explains the three steps before the camera opens
* A 3D preview to rotate on devices without AR
* A QR code on desktop that opens the same preview on the visitor's phone
* Works from Facebook and Instagram in-app browsers: visitors are guided to their normal browser, where AR works

**For you**

* Setup in one click, with no account and no API keys to copy
* Automatic 2D-to-3D conversion of your existing product photos
* Choose which product categories get AR
* Choose which product photo the 3D model is built from, or let the plugin pick the photo that matches the artwork's proportions
* Variable products supported, with AR per variation (for example per size)
* An AR status column in the Products list and a status indicator in the product editor
* The button matches your shop: follow your theme, or pick a style, accent colour, width and icon
* A fully styleable QR card: shape, size, colours, gradient, logo in the middle and card design, with a live preview in the settings
* `[art_in_ar_buttons]` shortcode to place the button anywhere, with per-placement attributes
* Five filters for developers to change what is shown and how
* Lightweight: no 3D model is loaded on your product page. The model only loads when a visitor opens the preview.
* No tracking, no ads and no third-party CDN on your product page

= Pricing =

The **free plan covers 3 artworks**, has no end date and needs no credit card. The AR previews stay live in your shop. No account and no email address are needed to start. An email address is optional and only needed to sign in to the ArtInAR dashboard from elsewhere, to upload artwork by hand, or to move to a paid plan.

Paid plans cover larger catalogues, from 250 up to 5,000 artworks. See [artinar.app](https://artinar.app/) for current plans and prices.

= Languages =

The plugin is fully translated into Dutch (`nl_NL`, `nl_BE`), German, French, Spanish, Italian, Portuguese (`pt_PT`, `pt_BR`), Japanese, Polish, Swedish, Danish and Russian. The AR preview page your customers see is available in 23 languages and follows the visitor's browser language. More translations are welcome at [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/artinar/).

== Installation ==

= Automatic installation =

1. In your WordPress admin, go to Plugins → Add New and search for "ArtInAR".
2. Click Install Now, then Activate. WooCommerce must be active.
3. The setup wizard opens. Tick the product categories that hold your artwork (or tick nothing to include every product).
4. Click Connect and approve the connection on WooCommerce's approval screen. Conversion to 3D starts straight away.
5. Done. The "View on your wall" button appears on each product as soon as its 3D model is ready.

= Manual installation =

Download the plugin, upload the `artinar` folder to `/wp-content/plugins/` and activate it under Plugins. Then continue with step 3 above.

= After setup =

* Change the button, the QR code and where they appear under Settings → Art In AR.
* Rerun the setup wizard at any time from Settings → Art In AR to change the categories.
* Follow progress in the AR column of your Products list.

== Frequently Asked Questions ==

= Do I need an account? =

No. Activate the plugin, approve the connection once in the setup wizard and your store is connected. No sign-up, no email address and no keys to copy. An email address is optional and only needed if you want to sign in to the ArtInAR dashboard from another device, upload artwork by hand, or move to a paid plan. You can add it at any time without losing anything.

= Is ArtInAR free? =

Yes, for 3 artworks. The free plan has no end date and needs no credit card, and its AR previews stay live on your product pages. The plugin itself is free and open source (GPL). Larger catalogues need a paid plan on the ArtInAR service, because the 3D models are generated and hosted there. See [artinar.app](https://artinar.app/) for current plans.

= What happens when I have more artworks than my plan covers? =

ArtInAR converts as many products as your plan holds. The plugin tells you how many were left out and links to the plan picker. Artworks that already have AR keep it.

= Do my customers need to install an app? =

No. AR runs in the mobile browser using the AR viewer built into the phone: AR Quick Look on iPhone and iPad, Scene Viewer on Android. The visitor taps "View on your wall" and the artwork appears on their wall.

= Which phones support AR? =

iPhones and iPads with iOS 12 or later, and most Android phones that support Google Play Services for AR (ARCore). That covers the large majority of phones in use. Devices without AR get a 3D preview they can rotate instead, and desktop visitors get a QR code to continue on their phone.

= How accurate is the size? =

The model is built at the dimensions of your WooCommerce product (Product data → Shipping → Dimensions), in the unit your store uses. As long as those dimensions are right, the artwork appears at its real size. You can also adjust the dimensions per product in the ArtInAR dashboard.

= Which photo is used for the 3D model? =

By default, ArtInAR compares each product photo's proportions with the product's dimensions and picks the photo that matches the artwork. That way a photo of the work hanging in a room is not turned into a 3D model of that room. You can also pick the photo yourself in the "ArtInAR — image for the 3D model" box in the product editor.

= Which of my products are converted to 3D? =

The ones in the product categories you tick in the setup wizard. Conversion starts by itself the moment you connect. Tick nothing and every product in your store is included. Because the free plan covers 3 artworks, choosing the category that holds your work makes sure they go to the right products. Within it, ArtInAR picks artworks with a photo and a size first, newest first, and you can choose other ones in your ArtInAR dashboard under Products. Artworks beyond your plan are paused, not deleted: their 3D button comes back when you move to a larger plan.

= How do I change which products get AR? =

Open Settings → Art In AR → Run setup wizard and adjust the categories on the Connect step. Saving sends the new selection to ArtInAR and starts converting straight away. Nothing that was already converted is lost.

= Does it work with variable products? =

Yes. Each variation can have its own 3D model, for example when you sell the same work in several sizes. The button follows the variation the customer selects.

= Does it work with my theme or page builder? =

The button is added through a standard WooCommerce hook, which works with most themes. If your theme or page builder (Elementor, Divi, Bricks, a block theme) does not show it where you want it, switch off automatic display and place the `[art_in_ar_buttons]` shortcode wherever you like.

= Will it slow down my product pages? =

No. The product page only loads a small script and stylesheet for the button. The 3D model loads only when a visitor opens the preview, on the ArtInAR preview page.

The optional living product image (off by default) adds one small script, and only on product pages. It starts after the page has finished loading, so the product photo still appears first. In the "3D model" display it then downloads the 3D viewer (about 1 MB, plus about 0.6 MB for the texture decoder) and the artwork's model in the background on computers; the "Light tilt" display downloads nothing more.

= Can the product photo move with the mouse? =

Yes, switch on Settings → Art In AR → Living product image. On a computer the main product photo then tilts gently towards the mouse, with a canvas edge, a soft shadow and a sheen that follows the light, and settles back when the mouse leaves. Choose "Light tilt" to turn the photo itself (works for every product), or "3D model" to swap in the artwork's own 3D model once it has loaded, which falls back to the light tilt for products without a model. Phones, tablets and visitors who ask their system for less motion keep the plain photo, and a click still opens your gallery's lightbox.

It finds the first image of the standard WooCommerce product gallery. For a theme with its own gallery, enter a CSS selector under Image selector, use the `artinar_living_image_selector` filter, or put `data-artinar-living="1"` on the element around the image.

= Does it work for visitors coming from Facebook or Instagram? =

Yes. The in-app browsers of Facebook and Instagram cannot start AR themselves. The preview page detects this and shows a button that opens the page in the phone's normal browser, where AR works.

= Nothing shows on the product page =

The button only appears once the product (or, for variable products, the selected variation) has a ready 3D model. Check the AR column in your Products list: "Queued" and "Processing" mean the model is still being made, "Failed" means the conversion did not work; the product editor shows why. If the column shows "No AR yet", make sure the product is in one of the categories you selected in the setup wizard and has a product photo.

= Can I change the button position? =

Yes. Under Settings → Art In AR you can pick a different WooCommerce hook, or switch off automatic display and use the shortcode.

= Can I change how the button looks? =

Yes. Under Settings → Art In AR → Appearance you choose the button style (follow your theme, filled, or outlined), an accent colour, the width, and whether an AR icon is shown. Each of these can be overridden for a single placement with a shortcode attribute.

= Which shortcode attributes are available? =

`[art_in_ar_buttons]` accepts:

* `product_id` — which product to show, so you can place the button on a page, post or template instead of only on the product page. Defaults to the current product.
* `text` — the button label for this placement.
* `style` — `theme`, `filled` or `outline`.
* `color` — accent colour as a hex code, for example `#4f39f6`.
* `width` — `full` or `auto`.
* `icon` — `yes` or `no`, to show the AR icon on the button.
* `qr` — `yes` or `no`, to show the QR code on desktop.
* `qr_display` — `popup` to keep the code behind the button, or `inline` to show it straight on the page.
* `qr_title` and `qr_note` — the texts around the QR code.
* `qr_color` — the colour of the code itself as a hex code. Defaults to the accent colour, then to black.
* `qr_bg` — the background behind the code: a hex code, or `transparent`.
* `qr_size` — how large the code appears, in pixels (120–400).
* `qr_style` — `rounded`, `square`, `dots` or `classy`.
* `qr_logo` — URL of a small logo to place in the middle of the code.
* `fallback` — the text shown when neither AR nor the QR code is available.
* `class` — extra CSS classes on the wrapper.

Example: `[art_in_ar_buttons product_id="123" style="filled" color="#4f39f6" width="auto"]`

Anything you leave out follows your site-wide settings, so several placements can each look different on the same page. The settings screen lists every attribute, including the QR-card ones.

= Can I change how the QR code looks? =

Yes. Under Settings → Art In AR you set the shape of the code, its size, colour (or a gradient), background, corner colour and an optional logo in the middle, plus the card around it: background, text colour, border, corner radius and shadow. A live preview shows the result as you type, and you get a warning when a colour combination is too light for phone cameras to read.

= Will a logo in the QR code stop it from scanning? =

Not if you keep it modest. The plugin raises the error correction level as soon as a logo is set and keeps the logo to under a third of the code's width. A simple, square, high-contrast logo works best. Always scan the result with a real phone before you leave it live. If the logo image cannot be loaded, the code is drawn without it.

= Can I customise the output in code? =

Yes. The plugin exposes five filters: `artinar_should_display` (render this placement at all), `artinar_preview_url` (the AR URL for a product), `artinar_button_text` (the label, per product), `artinar_settings` (all resolved settings for one placement) and `artinar_markup` (the final HTML).

For the living product image: `artinar_living_image_enabled` (load it on this page), `artinar_living_image_selector` (the image to bring to life) and `artinar_living_image_model_url` (the GLB model it shows). A theme can also mark its own image container with `data-artinar-living="1"`, optionally with `data-artinar-mode="tilt"` or `"model"`, `data-artinar-glb` and `data-artinar-strength`.

= Where is the AR preview URL stored? =

In the product meta field `art_in_ar_preview_url` (the key can be changed under Settings → Art In AR). ArtInAR fills it automatically. The value is read with `get_post_meta()`, so an ACF field with the same key works too.

= How do I disconnect? =

Deactivate the plugin, and revoke the ArtInAR key under WooCommerce → Settings → Advanced → REST API. ArtInAR can then no longer read your products.

= Does the plugin track my visitors? =

The plugin adds no ads, no tracking scripts and no external scripts to your product pages, and the QR-code library is bundled with the plugin. It counts how the button is used, per artwork and day, without anything about the visitor. To count sales after a 3D view, and compare them with sales to visitors who did not use the button, the visitor's own browser remembers for 30 days which artworks they saw and opened in 3D; you can switch that off under Settings → Art In AR → Count sales after a 3D view. What the plugin sends to the ArtInAR service, and when, is listed under "External services" below.

== Screenshots ==

1. Real AR, captured live: the artwork on the customer's wall at true scale, and from the side, with the depth of a real canvas.
2. The "View on your wall" button on a WooCommerce product page. On a computer it opens a QR code, so shoppers can continue on their phone.
3. The guided AR preview page, hosted by ArtInAR: three short steps, then native AR. Devices without AR get a 3D view to rotate.
4. The setup wizard: pick the categories that hold your artwork and approve the connection. No account, no keys, no card.
5. The AR column in your Products list shows where every artwork stands — ready, queued, processing, failed or not converted yet.
6. Match your shop: style the button and QR code with a live preview, or place them anywhere with a shortcode.

== Changelog ==
= 1.23 =
* **See your first artwork in AR right away.** As soon as the first 3D model is ready, a card appears on the dashboard, the plugins screen, your products and the setup wizard's last step, with a QR code to scan with your phone and hang the artwork on your own wall. Your own scans are not counted as visitors.
* **Keep access to your dashboard.** The same card asks for your email address, so you can sign in to your ArtInAR dashboard later and see what your visitors do. Optional, as before.
* **The setup wizard waits with you.** While the first models are being made, its last step refreshes by itself and shows the card the moment one is ready.
* **Clear when an artwork is outside your plan.** The AR column in Products shows "Bigger plan needed" for artworks your plan does not cover, linking to the plans, and the product's ArtInAR box explains it. These artworks are paused, not deleted: they come back when you move to a larger plan.
* **Missing sizes no longer stop AR.** When a product has no width or height, ArtInAR now estimates the size from the photo instead of skipping the artwork. The AR column shows the estimate ("Estimated: 60 × 80 cm"), and the product's ArtInAR box tells you which WooCommerce dimension fields to fill in for a true-to-scale view.
* The free plan now covers 3 artworks, and the setup wizard says so before you connect. Existing stores keep their 3 best artworks in AR (chosen first, then finished, most viewed and newest); the rest are paused, not deleted. Choose which ones in your ArtInAR dashboard under Products.

= 1.22 =
* **Tidier settings.** Settings → Art In AR is now split into tabs: Button, Phones & desktop, QR code, Living product image and Advanced. The live preview stays beside the form while you adjust the button, what phones and computers show, and the QR card. Saving keeps you on the tab you were on, and nothing about your existing settings changes.
* **See the artwork in 3D without a phone.** On a computer the "View on your wall" button now opens a popup with the artwork in 3D, to turn and zoom right there, with the QR code next to it for visitors who want it on their own wall. Close it with the cross, Escape or a click next to it.
* **AR in one tap on phones.** The button now opens the phone's own AR viewer straight away (Quick Look on iPhone, Scene Viewer on Android), with the artwork at its real size. In the browsers inside Instagram or Facebook, where AR cannot start, visitors still get the preview page that helps them out. Prefer the tips page first? Switch off Settings → Art In AR → Open AR straight away on phones.
* **See what your visitors do.** Your ArtInAR dashboard now shows how many visitors saw the button, opened the artwork in 3D and hung it on their wall. The plugin only counts per artwork and day; nothing about your visitors is sent or stored.
* **See what it sells.** Your dashboard now also shows how many artworks were bought after a 3D view, and for how much, and how often visitors who viewed an artwork in 3D buy it compared to visitors who only saw the button. The visitor's browser remembers for 30 days which artworks they saw and opened in 3D; the order confirmation page compares that with the order and sends only a count and the price of the artwork. Switch it off under Settings → Art In AR → Count sales after a 3D view.
* **Credit ArtInAR, if you like.** A new setting shows a small "3D and AR by ArtInAR" link under the button. It is off unless you switch it on.
* **A living product image, if you like.** Switch on Settings → Art In AR → Living product image and the main product photo comes to life on a computer: it tilts gently towards the mouse, with a canvas edge, a soft shadow and a sheen that follows the light, and settles back when the mouse leaves. Pick "Light tilt" for every product, or "3D model" to swap in the artwork's own 3D model once it has loaded. It starts only after the page has loaded, leaves phones, tablets and visitors who prefer less motion alone, and keeps your gallery's thumbnails and lightbox working. Off by default. Themes with their own gallery can point it at their image with a CSS selector, the `artinar_living_image_selector` filter or a `data-artinar-living="1"` attribute.
* **Fixed:** an empty "Preview URL meta key" field (for example after clearing it) hid the button on every product. An empty value now falls back to `art_in_ar_preview_url`, and saving an empty field stores that default. The same safeguard applies to the button position.
* Prefer the code straight on the page, as before? Set Settings → Art In AR → QR on desktop to "Straight on the product page", or use `qr_display="inline"` on a shortcode. "Also show the button on desktop" then adds a button that opens the 3D view.

= 1.21.1 =
* **Fixed: connecting got stuck after approving in WooCommerce.** The wizard sent you back to the Connect step with "The store was not connected", even when the approval had gone through, so the setup could never be finished.
* **Fixed: no way to reconnect once the connection was gone.** When your store was removed on the ArtInAR side or its WooCommerce key was revoked, the plugin kept saying it was connected and the setup wizard always opened on its last step. The plugin now notices this, shows the "almost ready" notice again, and the wizard opens on the Connect step. Your settings and category selection are kept.

= 1.21 =
* **Your house style in two clicks.** Under Settings → Art In AR you now pick your brand colour and one of five styles — Soft, Minimal, Bold, Dark or Classic. That fills in the QR code and card colours in one go, and the live preview shows the result before you save. Every setting stays adjustable afterwards.
* The ring and the pulse around the QR code now follow the colour of the code, so they sit naturally inside a tinted card.
* The AR button switches to dark text on a light brand colour such as yellow, where white text was hard to read.

= 1.20 =
* The "ArtInAR is almost ready" notice now has a Dismiss button. Once you dismiss it, it stays away for your user account; you can still open the setup wizard from Settings → Art In AR.
* The AR button no longer overflows its column when set to full width in block themes such as Twenty Twenty-Five.

= 1.19 =
* Tested with WordPress 7.1 and WooCommerce 11.1.
* The setup wizard page now carries its own title, so it no longer triggers a PHP deprecation notice on recent PHP versions.

= 1.18 =
* **Connecting now goes through WooCommerce's own approval screen.** Instead of the plugin quietly creating an API key on your behalf, WooCommerce asks you to approve the connection and shows exactly what is being granted. The key is generated by WooCommerce and handed straight to ArtInAR, so it never travels through a form — and you can revoke it any time under WooCommerce → Settings → Advanced → REST API, where it now appears like any other connected app.
* Your category selection travels along with the approval, so the first conversion still starts on the products you picked.
* Nothing changes for stores that are already connected; existing keys keep working.

= 1.17 =
* **The QR card is yours to design.** Under Settings → Art In AR you now set the card's background, text colour, border, corner radius and shadow, and you can switch off the pulsing ring around the code. Until now the card was always a white box with a hairline border and a soft shadow, which sat awkwardly inside a dark or minimal theme.
* **You can see what you are choosing.** The settings screen shows a live preview of the card, drawn by the same code your shop uses, and it updates as you type — no more saving and jumping to a product page to find out what a colour looks like.
* **Choose where the code sits.** Pin the card to a single column or to a row at every width, and align its contents left, centred or right.
* **Show both, if you want both.** A computer can now show the button next to the code, opening the 3D preview on the big screen, and a phone can show the code next to the button.
* **Richer codes.** A second colour fills the code with a gradient, and the three corner markers can take a colour of their own. The corner markers stay flat whatever you pick, because a camera locks onto those first. One click also drops your site logo into the middle of the code.
* **Fixed: the QR size setting did nothing on desktop.** The code was pinned to 150 pixels on screens wider than 600px — exactly where the code is shown — so raising the size only ever had an effect on a narrow window. It now follows the size you set.
* Every new setting also works per placement as a shortcode attribute; the settings screen lists them all.

= 1.16 =
* **You choose which photo becomes the 3D model.** Products with more than one image now have an "ArtInAR — image for the 3D model" box in the product editor, where you pick the photo the model is built from. Until now the featured image was always used, so a shop that leads with a photo of the artwork hanging in a room ended up with a 3D model of that room.
* **Products you never touch get fixed by themselves.** Left on "Automatic", the platform compares each photo's proportions with the product's width and height and picks the one that matches — a photo of the artwork itself is cropped to its real proportions, a room shot almost never is. Your featured image is only passed over when it clearly does not fit and another photo clearly does.
* Your choice is also visible and editable in the ArtInAR dashboard; both sides write to the same product setting.
* Changing the image starts a new 3D conversion automatically.

= 1.15 =
* **The desktop QR code is now yours to style.** Under Settings → Art In AR you choose its shape (rounded, square, dots or classy), how large it appears, its colour and its background — and every one of those also works per placement as a shortcode attribute: `qr_style`, `qr_size`, `qr_color`, `qr_bg`.
* **You can put your logo in the middle of the code.** Pick it from your media library; the code's error correction is raised automatically so it still scans, and if the image cannot be loaded the code is drawn without it rather than not at all.
* **The QR code no longer has to be your button's accent colour.** It used to take that colour whatever it was, so a shop with a light accent published a code that phone cameras could not read. It now has its own colour setting, and the settings screen warns you when the combination is too light to scan.
* The code is drawn at twice its displayed size, so it is sharper on high-density screens.
* All new texts are translated into the 13 bundled languages.

= 1.14 =
* **The plugin has a new name: "AR for WooCommerce – Augmented Reality & 3D Product Viewer for Art (ArtInAR)".** It is the same plugin by the same author — nothing about your setup, settings or AR previews changes. The old name said "2D to 3D Art", which described the technique rather than what the plugin is, so shop owners looking for augmented reality for WooCommerce never found it. Inside WordPress you will still find it under Settings → Art In AR.
* Tested with WordPress 7.0.3.

= 1.13 =
* **The setup wizard now picks up where you left off.** Reopening it dropped you back at step one, even on a store that was set up months ago. It resumes at the step you reached, and the step bar is clickable so you can go back.
* **The final step tells you what is actually happening.** It used to guess: two hours after connecting it flipped to "no products have AR yet" and told you to upload artwork by hand, even while conversion was still queued. It now shows real progress ("3 of 12 done"), and says so plainly when something is stuck, when a product has no usable image, or when your keys were refused.
* Fixed: the heading said "You're all set" while the line right below it warned that nothing had AR yet. The heading now matches the actual state.
* Fixed: "Check again" showed the same cached numbers for up to twelve hours. It now fetches fresh status.
* **Every step explains what it does and why.** The difference between connecting your store and choosing which products get AR was easy to miss — they are one step, and the wizard now says so.
* Products without a SKU are no longer skipped. A SKU is optional in WooCommerce and art shops often leave it empty, which silently kept whole catalogues out of AR.
* The free plan now covers 5 artworks instead of 10.
* At the end of setup, a short note on what a paid plan adds — with a "Keep it simple" link for anyone who would rather not see it again.
* All new and changed texts are translated into the 13 bundled languages.

= 1.12 =
* **The AR button now matches your shop.** New appearance settings under Settings → Art In AR: pick a button style (follow your theme, filled, or outlined), a width, an accent colour, and whether the AR icon shows. Leave the colour empty and the button keeps using your theme's own colours.
* Every one of those settings can be overridden per placement with a shortcode attribute, so a button in a sidebar can look different from the one on the product page.
* The `[art_in_ar_buttons]` shortcode now takes a product, so you can place the AR button on pages, posts and templates instead of only on the product page itself.
* **Choose which products get AR.** The setup wizard now asks which product categories to convert. Only those are sent to ArtInAR — handy because the free plan covers 10 artworks, and this makes sure they go to the work you actually want to show in AR. Tick nothing to convert everything.
* While conversion is running the wizard says so, instead of showing an empty result: the AR button appears on each product as its model becomes ready.
* All 36 new texts are translated into the 13 bundled languages.

= 1.11 =
* **No account needed to get started.** The setup wizard used to ask for an email address before it would do anything, which is exactly where most people stopped. One click now connects your store, converts your first artworks and puts the AR button live. Nothing to sign up for, nothing to copy.
* An email address is now optional and asked for later — once you have seen AR working on your own shop — because that is all it is for: signing in to the dashboard from elsewhere, uploading artwork by hand, or moving to a paid plan. Adding it later keeps everything you already have.
* Translated all the new wizard texts into the 13 bundled languages.

= 1.10 =
* Fixed: the button text, fallback text and QR texts now follow your site language. They were saved in English when the plugin was activated — before the plugin's own translations were loaded — so shops in the other twelve bundled languages saw English texts even though the translation was there. Already have those texts saved? Clear the field under Settings → Art In AR to get the translated default back.
* The setup wizard and the settings screen now show the default text as a greyed-out placeholder instead of filling it in. That keeps the text following your site language, so it stays correct if you ever switch languages.
* Clearer about pricing: the description and a new FAQ entry now state up front that the free plan covers 10 artworks, has no end date and needs no credit card.

= 1.9 =
* Added a one-time, dismissible review request that appears only after your store is connected and already has an AR-ready product — a gentle nudge at a good moment, never incentivised.
* Sharpened the description and FAQ for discoverability, and translated the new texts into all 13 bundled locales.

= 1.8 =
* You can now see each product's AR status directly in WordPress: a new "AR" column in the Products list and a status indicator in the product editor (AR ready / processing / queued / failed / no AR yet), so you no longer need to open the ArtInAR dashboard to check where a product stands.
* Translated the new admin texts into all 13 bundled locales.

= 1.7 =
* Added six new bundled translations: Brazilian Portuguese (pt_BR), Japanese (ja), Polish (pl_PL), Swedish (sv_SE), Danish (da_DK) and Russian (ru_RU). ArtInAR now ships in 13 locales.

= 1.6.1 =
* Confirmed compatibility with the latest WordPress (7.0.2) and updated the WooCommerce compatibility to the current 10.9 release line.

= 1.6 =
* The desktop QR code is now enabled by default, so visitors on desktop can immediately scan to view artwork in AR on their phone. You can still turn it off under Settings → Art In AR.
* When connecting your store, your WordPress site title is now sent as the shop name in ArtInAR.
* The setup wizard now shows which ArtInAR plan your store is on and how many of its products are in use.
* Added a notice for when your plan is full. ArtInAR only converts as many products as your plan holds; until now the artwork that didn't fit was skipped without WordPress telling you. The notice reports how many were left out and links straight to the plan picker.
* Tested for compatibility up to WordPress 7.0.2.

= 1.5 =
* Added a setup wizard that opens on activation: start a free demo and connect your store to ArtInAR (one-click, email only — it provisions the account and creates the WooCommerce REST key automatically), choose how the button is displayed, and see a final readiness check.
* Added a "Setup" link on the Plugins screen and a "Run setup wizard" button on the settings page.
* Added translations for French (fr_FR), Spanish (es_ES), Italian (it_IT) and Portuguese (pt_PT), and refreshed the Dutch and German translations. Bundled translations are now loaded for self-hosted installs.

= 1.4 =
* The button and QR code now link to a hosted AR preview page (interstitial) via a per-product `art_in_ar_preview_url` meta key, instead of launching native AR directly. On-boarding and the 3D/AR experience now live on that page.
* Settings: replaced the GLB/USDZ meta keys with a single "Preview URL meta key".
* Removed the in-plugin native AR launch and QR hash auto-open (now handled by the preview page).

= 1.3 =
* QR fallback redesign to boost AR engagement: larger, more scannable QR code, a product image teaser with an AR badge, a benefit-led default title, and an attention-drawing pulse.

= 1.2 =
* Fixes for WooCommerce

= 1.1 =
* Add support for WooCommerce variable products: AR/3D models can now be set per variation.
* Refactor model URL retrieval into a reusable helper method.

= 1.0.0 =
Initial release.


== Upgrade Notice ==
= 1.23 =
See your first artwork in AR on your own wall straight from wp-admin, and see in the product list which artworks are outside your plan or have an estimated size.

= 1.22 =
Visitors on a computer now see the artwork in 3D in a popup, phones open AR in one tap, and your dashboard shows how visitors use the button and what sells after a 3D view.

= 1.21.1 =
Fixes connecting: the setup no longer gets stuck after approving in WooCommerce, and a lost connection can be restored from the setup wizard.

= 1.21 =
Match the QR card to your house style in two clicks: pick your brand colour and a style.

= 1.20 =
The "almost ready" setup notice can now be dismissed for good, and the full-width AR button no longer overflows in block themes.

= 1.19 =
Tested with WordPress 7.1 and WooCommerce 11.1. Fixes a PHP deprecation notice on the setup wizard page.

= 1.18 =
Connecting now goes through WooCommerce's own approval screen, so you see exactly what is granted and can revoke it like any other app. Existing connections keep working.

= 1.17 =
Design the QR card yourself, with a live preview in the settings. Also fixes the QR size setting, which did nothing on screens wider than 600px.

= 1.16 =
Choose which product photo the 3D model is built from, or let the plugin pick the photo that matches the artwork's proportions.

= 1.15 =
Style the desktop QR code: shape, size, colour, background and an optional logo. Existing QR codes look exactly as they did.

= 1.13 =
The setup wizard resumes where you left off and shows real progress. Products without a SKU are now included.

== External services ==

This plugin connects to the ArtInAR service (https://artinar.app), run by Roesware, which turns your artwork photos into 3D models and hosts the AR preview pages. Without it the plugin cannot show AR. Nothing is sent before you start the connection in the setup wizard.

What is sent, and when:

* **When you connect your store** (setup wizard): your store URL, your site title, a connection secret generated for your store, the product categories you selected and, only if you enter one, your email address. WooCommerce then shows its own approval screen; once you approve, WooCommerce creates an API key and hands it to ArtInAR. With that key ArtInAR reads your products (titles, dimensions, photos, categories) and writes the AR preview URL and status back to the product. You can revoke the key at any time under WooCommerce → Settings → Advanced → REST API.
* **When you open the Products list or the product editor**: the IDs of the products on screen, to fetch their AR status.
* **When you open the setup wizard**: a request for your plan and conversion progress. Saving a new category selection sends the selected category IDs.
* **When you open the ArtInAR dashboard from WordPress**: a request for a one-time sign-in link.

On your product pages:

* **Counts.** When the button or QR code comes into view, and when a visitor opens the 3D view or AR, the visitor's browser sends a count to artinar.app: the short code of the artwork and what happened (for example "seen" or "opened AR"). The first time in 30 days that a browser sees or opens an artwork is sent as a separate count, so the dashboard can count visitors rather than page views; the browser keeps that list itself. On the order confirmation page, the artworks in the order that were seen or opened in that browser are counted with the price of the order line. No cookies, no visitor ID and nothing else about the visitor is sent; ArtInAR stores only totals per artwork and day, which you see in your ArtInAR dashboard.
* **Sales after a 3D view.** When a visitor sees the button of an artwork, and when they open it in 3D or AR, the plugin stores the product ID and the time in the visitor's own browser (localStorage, 30 days; the list itself is never sent). On the order confirmation page, for each ordered artwork the visitor saw or viewed, the browser sends whether it was viewed in 3D, the short code of the artwork, the price of that order line and the currency to artinar.app. No order number, customer details or anything else about the order or the visitor is sent. Switch it off under Settings → Art In AR → Count sales after a 3D view.
* **The 3D view.** On a computer, the popup shows the AR preview page from artinar.app inside the page, which loads the 3D model from artinar.app.
* **Living product image** (only when you switch it on, with the "3D model" display): on a computer, the visitor's browser downloads the artwork's 3D model from artinar.app once the page has loaded.
* **AR.** On a phone, the button opens the 3D model from artinar.app in the phone's own AR viewer (AR Quick Look on iOS, Scene Viewer on Android, which is run by Google). With "Open AR straight away on phones" switched off, it opens the AR preview page on artinar.app instead.

The QR-code library (`qr-code-styling`) is bundled with the plugin and served from your own site. So are, for the living product image, Google's `<model-viewer>` 4.4.0 (Apache-2.0, https://github.com/google/model-viewer, unmodified `dist/model-viewer.min.js` from the npm package `@google/model-viewer`) and the Basis Universal texture transcoder from three.js 0.183.2 (Apache-2.0, https://github.com/BinomialLLC/basis_universal); see `assets/js/vendor/README.txt`. Neither loads anything from a third-party CDN.

ArtInAR terms of use: https://artinar.app/terms
ArtInAR privacy policy: https://artinar.app/privacy
