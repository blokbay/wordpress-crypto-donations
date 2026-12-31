=== Blokbay Crypto Donations – Decentralized USDT & USDC Payments ===
Contributors: blokbay
Tags: crypto donations, donate button, givewp, usdt, bitcoin
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Decentralized Crypto Payment Gateway for crypto donations: donate button and GiveWP gateway, USDT, USDC, ETH, BTC and SOL. 1% fee.

== Description ==

Decentralized Crypto Payment Gateway. Blokbay Crypto Donations lets nonprofits, open source projects, creators and causes accept crypto donations on any WordPress site, in two ways:

* **Crypto donate button** (block and shortcode) for any WordPress site: suggested amounts, a custom amount, an optional purpose and a thank-you message. No donation plugin needed.
* **GiveWP crypto gateway**: adds "Crypto (Blokbay)" to the payment methods of GiveWP, for forms built with the visual form builder and for the option-based forms.

The donor chooses the coin and the network on a Blokbay payment page with your site name, pays from a connected wallet or by address and QR code from any wallet or exchange, then comes back to your site.

= The donation arrives in your wallet right away =

Blokbay never holds your money. When the donor pays from a connected wallet, each payment is split in the same transaction by a public smart contract on the EVM networks: your organization receives its share in its own wallet the moment the donor pays. When the donor pays by address and QR code, they make two exact transfers, one of them to your address (Bitcoin always works this way). There is no balance on our side, so there are no funds to be held, frozen or released later.

= Simple pricing =

* Fixed fee of 1% of each donation, withheld automatically: your wallet receives 99%.
* No monthly fee, no setup fee, no fixed cost per donation.
* The donor pays the network fee of their own transfer.

= No paperwork =

Open your Blokbay account with your email, add your wallet addresses, create your keys and paste them in WordPress. No documents to send.

= Coins and networks =

* USDT and USDC on Ethereum, BNB Smart Chain (BSC), Arbitrum, Polygon and Solana.
* USDC on Base.
* ETH on Ethereum, Base and Arbitrum.
* SOL on Solana.
* Bitcoin (BTC), for donations from the equivalent of 100 USD.

Amounts are set in USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED; the donor pays in crypto at the current exchange rate.

= Crypto donate button =

Add the "Crypto donate button" block, or the shortcode, to any page or post:

`[blokbay_donate amounts="10,25,50,100" currency="USD" allow_custom="yes" purpose="Clean water, School meals" title="Support our work" button="Donate in crypto"]`

* `amounts`: suggested amounts, separated by commas (up to 8).
* `currency`: USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED.
* `allow_custom`: `yes` or `no`, to let donors type their own amount (between the minimum and maximum of the settings).
* `purpose`: one purpose is shown as text; several purposes, separated by commas, become a list the donor chooses from. The purpose is saved with the donation.
* `title` and `button`: texts of the form.

Every attribute is optional: the defaults come from Settings > Crypto donations. Currency, amounts and purposes are signed in the form, so a donor cannot change them. Donations are listed under "Crypto donations" in the admin menu, with amount, purpose, status, optional email and blockchain transaction. When the donor comes back, the same page shows your thank-you message; if the confirmation is still on its way, the page checks the payment status with the Blokbay API.

= GiveWP crypto gateway =

* Works with GiveWP 3.x forms (visual form builder) and with option-based forms.
* The donation stays pending while the donor pays and is marked complete when the signed webhook arrives; the blockchain transaction hash is saved as the transaction id, with a donation note.
* If the webhook is late, the return to your site checks the payment status with the Blokbay API before showing the GiveWP receipt.
* An expired payment marks the pending donation as abandoned; a payment that arrives later still completes it, because the funds are already in your wallet.
* One-time donations. Recurring donations are not supported: crypto transfers are pushed by the donor and cannot be charged automatically.

= Optional: a private chat button =

Give your donors a private way to write to you: turn on the chat button in Settings > Blokbay Chat, write your @nickname and a button on your site opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your donors sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. The button is off by default, it is a plain link and it never appears on pages with a donation form. Your donors can also send you USDC or USDT in the chat; the fee is 1% and is paid by the person who receives.

= Security =

* Signed webhooks (HMAC SHA-256, 5 minute tolerance), checked in constant time, with the amount and currency of the donation checked before it is completed.
* Idempotent payment creation for GiveWP donations: a repeated attempt for the same donation and amount reuses the same payment.
* Nonce on the donate form and a light limit on failed attempts (expired page, tampered form, refused amount): 60 every 10 minutes from the same address, adjustable with the `blokbay_donations_rate_limit` filter. Donations started are limited too: 5 every 10 minutes from the same address (`blokbay_donations_new_limit` filter; behind Cloudflare or a local reverse proxy the real visitor address is used). Donations still waiting after 24 hours go to the trash and are restored if the payment arrives later. Only administrators see the donations. No data stored in cookies.

You remain responsible for your fundraising, for the use of the donations and for your obligations towards your donors and the authorities. This plugin does not issue tax receipts.

== External services ==

This plugin connects to the Blokbay payments service (https://blokbay.com), which is needed to create and confirm crypto payments. Nothing is sent until a visitor presses the donate button or chooses "Crypto (Blokbay)" in a GiveWP form, or until an administrator presses one of the buttons of the settings page described below.

What is sent and when:

* Opening the plugin settings page sends nothing. In the admin area the plugin contacts Blokbay only when an administrator presses one of the buttons below.
* "Connect with Blokbay" (button in the settings): the plugin first asks `https://blokbay.com/api/v1/connect/status` whether the one-click connection is available (no site or user data is sent; the answer is cached for up to 6 hours). The browser is then sent to `https://blokbay.com/connect` with the address of the site, the address to come back to, the webhook address of the site, the platform name ("wp-donations"), the language of the administrator, a random state and a code challenge. After the administrator confirms on blokbay.com, the plugin sends the one-time code and its code verifier to `https://blokbay.com/api/v1/connect/token` and receives the API keys of the account, which it saves in the plugin settings.
* "Start with just a wallet" (Activate button): the plugin sends to `https://blokbay.com/api/v1/connect/express` the address of the site, its webhook address, the platform name, the language, and the email and wallet address typed in the form. Blokbay creates an account for that email and answers with the API keys.
* "Check connection" (button in the Status panel of the settings; it also runs once right after a successful "Connect with Blokbay" or "Activate"): the plugin asks `https://blokbay.com/api/v1/connect/status` (no data is sent) and `https://blokbay.com/api/v1/account` with your secret key. Blokbay answers with yes/no flags (wallet set, webhook set and its host name), the coins the account can receive and the amount and date of the last payment received. No customer data is sent. The answer is kept for one day to show the panel.
* When a donor presses the donate button, the plugin sends to `https://blokbay.com/api/v1/payments`, with your secret key: the amount, the currency, a reference (`bbd-` followed by the id of the donation record), a description (the purpose, or "Donation to" and the site name), the email of the donor only if they typed one, the address of the page to come back to (it contains the id of the donation record and a random key) and the address of the same page for a cancelled payment, with an `Idempotency-Key` header. The donor is then redirected to the Blokbay payment page `https://blokbay.com/pay/<payment id>`.
* When a donor chooses "Crypto (Blokbay)" in a GiveWP form, the plugin sends the same kind of request with the donation amount and currency, the reference `give-` followed by the donation id, a description with the form title, the email of the donor, the GiveWP return address (signed by GiveWP) and the cancel address, with an `Idempotency-Key` header built from the donation id, its purchase key and the amount.
* When the donor comes back and the donation is not yet confirmed, the plugin asks `https://blokbay.com/api/v1/payments/<payment id>` for the payment status (no donor data is sent).
* Blokbay sends signed webhook requests to your site (`https://your-site/?blokbay-donations-listener=1`) when a payment is paid or expires. The plugin only reads them.

Blokbay Chat (https://chat.blokbay.com), only if you turn on the optional chat button:

* The chat button is off by default. When you turn it on in Settings > Blokbay Chat, the plugin puts on your site a link to `https://chat.blokbay.com/@your-nickname`. Blokbay Chat is a messaging service operated by Blokbay, the author of this plugin.
* The plugin itself sends no data to Blokbay Chat, neither from your site nor from your dashboard: no remote request, no script, font, image or iframe from outside, no cookie. It cannot check whether a nickname exists.
* When someone clicks the button, or a link to the chat in the settings page, their browser opens chat.blokbay.com in a new tab, as with any other link. The address contains your nickname and nothing about the visitor, the page or the product, and the button asks the browser not to tell the chat which page the visitor came from. From then on the visitor is using Blokbay Chat, under its own terms.
* Terms of use of Blokbay Chat: https://chat.blokbay.com/terms
* What Blokbay Chat stores and for how long: https://chat.blokbay.com/what-we-store

No data is sent to any other service, and the plugin does not collect usage statistics.

Terms and privacy of the Blokbay payments service:

* Terms of service: https://blokbay.com/terms
* Privacy policy: https://blokbay.com/privacy
* API documentation: https://blokbay.com/docs/api

== Installation ==

1. Install the plugin from Plugins > Add New (search "Blokbay crypto donations"), or upload the zip in Plugins > Add New > Upload plugin, then activate it.
2. Open your Blokbay dashboard at https://blokbay.com/dashboard/gateway ("Payments on your site"): add the wallet addresses of your organization, create the secret key (shown only once) and copy the public key and the webhook signing secret.
3. In Settings > Crypto donations: paste the secret key, the public key and the webhook signing secret, choose the default currency and suggested amounts, and save.
4. In the Blokbay dashboard set the webhook URL shown on the settings page (`https://your-site/?blokbay-donations-listener=1`) and press "Send a test event".
5. Donate button: add the "Crypto donate button" block or the `[blokbay_donate]` shortcode to a page.
6. GiveWP: in Donations > Settings > Payment Gateways enable "Crypto (Blokbay)", then enable it in your forms.
7. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, make a donation and press "Simulate payment" on the payment page: no money moves. While test mode is on, real donations can also be completed without any payment, so turn it off before real sales.

== Frequently Asked Questions ==

= Do I need GiveWP? =

No. The donate button works on any WordPress site. If GiveWP is active, the plugin also adds the crypto gateway to GiveWP. Both use the same keys and the same webhook.

= Does Blokbay hold the donations? =

No. Payments from a connected wallet are split in the same transaction and your share goes straight to your wallet. Payments by address and QR code are two exact transfers made by the donor, one of them to your address. Blokbay has no balance in your name.

= How much does it cost? =

A fixed 1% of each donation, withheld automatically. There is no monthly fee and no fixed cost.

= Do I have to send documents? =

No. You open the account with your email and add your wallet addresses.

= Which currencies can I use for the amounts? =

USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED. The amount is converted to crypto at the current public exchange rate, locked when the donor chooses the coin.

= Can a donor reverse a donation? =

No. A confirmed blockchain transfer cannot be charged back by the payer. If you want to give a donation back, you send it from your wallet.

= Does it issue tax receipts? =

No. The plugin records the donation and, with GiveWP, the usual GiveWP receipt is shown and sent. Any receipt or statement required where you operate remains your responsibility.

= My pages are cached. Does the donate button still work? =

The form carries a WordPress nonce. If a cached page is older than the nonce lifetime (12 to 24 hours), the donor sees "The page had expired. Please try again." with a fresh form after reload. Exclude the donation page from the cache, or keep its cache time under 12 hours.

= Is there a test mode? =

Yes. In the Blokbay dashboard (https://blokbay.com/dashboard/gateway, "Payments on your site") turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real donations on your site can also be completed without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

= Can donors write to me in private from my site? =

Yes, if you turn on the chat button. Open [chat.blokbay.com](https://chat.blokbay.com/), sign in with your crypto wallet and choose your @nickname, then go to Settings > Blokbay Chat in WordPress, write the nickname, turn the button on and save. Your donors need a crypto wallet such as MetaMask to sign in. Messages are end-to-end encrypted: only you and your donor can read them. If you also use the plugin Blokbay Chat Button, the button appears once.

= Where do I get support? =

Use the support forum of this plugin or write to mail@blokbay.com.

== Screenshots ==

1. The crypto donate button with suggested amounts, custom amount and purpose.
2. The Blokbay payment page: the donor chooses the coin and pays from their wallet.
3. "Crypto (Blokbay)" in a GiveWP form.
4. Settings > Crypto donations.
5. The list of crypto donations in the admin.

== Changelog ==

= 1.2.0 =
* New, optional and off by default: a chat button that opens an end-to-end encrypted chat with you on Blokbay Chat. Turn it on in Settings > Blokbay Chat with your @nickname. It is a plain link: no script, no request from your site, never on pages with a donation form.
* No change to how payments work. If you do not turn the button on, nothing changes on your site.
* Tested with WordPress 7.2.

= 1.1.2 =
* Privacy: opening the settings page no longer contacts Blokbay. The connection check runs only when you press "Check connection" (new button in the Status panel), "Connect with Blokbay" or "Activate".
* Translations are no longer bundled in the plugin: WordPress loads them from translate.wordpress.org. The .pot file stays in /languages.
* The "External services" section of this readme lists every request to blokbay.com, with what is sent and when.

= 1.1.1 =
* Security: only administrators can see and manage the crypto donations (donor names and emails).
* Light limit on donations started from the same address: 5 every 10 minutes (`blokbay_donations_new_limit` filter). Behind Cloudflare or a local reverse proxy the real visitor address is used.
* Donations still waiting after 24 hours go to the trash; a payment that arrives later restores them and marks them paid.

= 1.1.0 =
* Connect with Blokbay in one click: a button in the settings signs you in to Blokbay, lets you confirm your wallet address and brings you back with the API keys and the webhook set up. Nothing to copy.
* Start with just a wallet: enter a wallet address and an email in the settings and press Activate; payments go straight to that wallet.
* New "Status" panel in the settings: connection, wallet, signed test event from Blokbay and last payment, with a link to fix what is missing.
* Customers only see the coins your account can really receive (Bitcoin and SOL only when you have added those addresses).
* Help box for store owners who do not have a wallet yet.
* Saved keys keep working: sites already set up need no action.

= 1.0.1 =
* The GiveWP payment method label now lists all five coins: "Crypto (USDT, USDC, ETH, BTC, SOL)", in all languages.

= 1.0.0 =
* First release: crypto donate button (block and shortcode) with suggested amounts, custom amount, purpose and thank-you message; GiveWP gateway for visual builder and option-based forms; signed webhooks; status check when the donor comes back; translations in 15 languages.

== Upgrade Notice ==

= 1.2.0 =
New optional chat button, off by default. Payments and your saved settings do not change.

= 1.1.2 =
The settings page makes no request to Blokbay until you press a button. Translations now come from translate.wordpress.org.

= 1.1.1 =
Security update: donations visible only to administrators, light limit on new donations, cleanup of unpaid donations.

= 1.1.0 =
One-click setup with "Connect with Blokbay", a wallet-only start and a status panel. Saved keys keep working.

= 1.0.1 =
The GiveWP payment method label lists all five accepted coins.

= 1.0.0 =
First release.
