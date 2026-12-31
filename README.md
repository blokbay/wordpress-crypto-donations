# Blokbay Crypto Donations – Decentralized USDT & USDC Payments

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**Full guide, FAQ and setup in 16 languages: [Crypto donations for WordPress](https://blokbay.com/crypto-payment-gateway/crypto-donations)**

Accept donations in USDT, USDC, ETH, Bitcoin and SOL on any WordPress site, paid straight to the wallet of your organization. 1% per donation, no monthly fee. License GPL-2.0-or-later.

## Two ways to use it
- **Donate button**: shortcode `[blokbay_donate]` or the *Crypto donate button* block. Suggested amounts, custom amount with minimum and maximum, fixed or selectable purpose, optional email, thank-you message on the same page.
- **GiveWP gateway**: adds *Crypto (Blokbay)* to GiveWP donation forms, both the visual form builder (v3) and classic forms. The donation is completed by the signed webhook, with the transaction hash in the donation notes.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real donations on your site can also be completed without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Facts
| | |
|---|---|
| What it is | WordPress plugin to accept crypto donations, with a donate button and a GiveWP payment gateway |
| Coins | USDT, USDC, ETH, BTC, SOL |
| Fee | 1% per donation, no monthly fee, no setup fee |
| Custody | Non-custodial: each donation goes from the donor to your own wallet |
| Documents | None required to start |
| Donations | One-time (no recurring donations) |
| Requirements | WordPress 6.6+, PHP 7.4+; GiveWP 3.x or 4.x for the gateway part |
| License | GPL-2.0-or-later |
| Version | 1.2.0 |

## Optional chat button (since 1.2.0)
Off by default. In **Settings > Blokbay Chat** write your @nickname and turn the button on: your site shows a plain link that opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your donors sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. No script and no request from your site; never on pages with a donation form.

## FAQ
**How do I add a crypto donation button to WordPress?**
Install the plugin, connect it to a Blokbay account with your wallet addresses, then add the *Crypto donate button* block or the `[blokbay_donate]` shortcode to any page.

**Does it work with GiveWP?**
Yes. It adds a crypto payment gateway to GiveWP forms (visual builder and classic forms).

**Can donors change the amount or the purpose?**
Only within the options you set. Amounts, currency and purposes are signed in the form, so they cannot be tampered with.

**Does the plugin issue tax receipts?**
No. It records the donation and the transaction; receipts and tax rules stay with your organization.

**Who holds the money?**
Your organization. Donations go straight to your wallet; Blokbay never holds them.

## Install
1. Download the zip from [Releases](../../releases) and upload it in Plugins > Add New Plugin > Upload Plugin.
2. Blokbay dashboard > **Payments on your site** (https://blokbay.com/dashboard/gateway): add your wallet addresses, create the **secret key**, copy the **public key** and the **webhook signing secret**.
3. Settings > **Crypto donations**: paste the keys and save; set the webhook URL shown there in Blokbay.
4. Add the block or the shortcode, or enable *Crypto (Blokbay)* in GiveWP.
5. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, make a donation and press "Simulate payment" on the payment page: no money moves. While test mode is on, real donations can also be completed without any payment, so turn it off before real sales.

Docs: https://blokbay.com/docs/api · All plugins: https://blokbay.com/crypto-payment-gateway#plugins · Terms: https://blokbay.com/terms · Privacy: https://blokbay.com/privacy · Support: mail@blokbay.com
