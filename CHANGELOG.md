# GlobalPost Shipping Changelog

File headers (`@version` / `@updated`) record the release that last modified
each file, not the current release, the same convention as Zen Cart core.

## v1.0.0 (not released yet)

First version.

- Live GlobalPost prices at checkout for orders that leave the United States: Plus with duties and taxes included, Standard and Economy.
- Standard and Economy only in the countries where the duties are not included, or everywhere, as you set it.
- "Duties and Taxes Included" only on a price that shows the duties. Otherwise the service is not offered.
- The delivery days as Stamps.com gives them with each price.
- Your USPS module steps aside where GlobalPost has a price, and works as before everywhere else. So does one that you install later.
- Sign-in on Stamps.com's own page, for a live and a test account. It renews itself, and an email tells you when it ends.
- One HS code for every product, or others by product, category and attribute on a page of their own, with import and export as a CSV or text file.
- The list of countries with duties included keeps itself up to date. Each country can be disabled on a page of its own.
- Several boxes, a handling fee, tax, and stores in another currency.
- Labels from the order page: the form comes filled in with the address, the box and the customs form, and shows the price before you buy. Print again, void, a sample to try your printer, and a list of all labels with their cost.
- The tracking number goes into the order's history and to the customer by email. The order can get a new status.
- The SCAN form for the end of the day: one barcode for all USPS packages on your Stamps.com account, no matter where you printed their labels. Print it again for 30 days. A program of your own can fetch it too.
- Admin page with the keys, the sign-in, a form to try a price, and the last prices at checkout.
- All page text is in language files.
- Your HS codes and the list of labels stay when you uninstall.
