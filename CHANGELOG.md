# GlobalPost Shipping Changelog

File headers (`@version` / `@updated`) record the release that last modified
each file, not the current release, the same convention as Zen Cart core.

## v1.0.0 (not released yet)

First version.

- Live GlobalPost prices at checkout for orders that leave the United States: Plus with duties and taxes included, Standard and Economy.
- Standard and Economy only in the countries where the duties are not included, or everywhere, as you set it.
- "Duties and Taxes Included" only on a price that shows the duties. Otherwise the service is not offered.
- The delivery days as Stamps.com gives them with each price.
- Your USPS module steps aside where GlobalPost has a price, and works as before everywhere else.
- Sign-in on Stamps.com's own page, for a live and a test account. It renews itself, and an email tells you when it ends.
- One HS code for every product, or others by product, category and attribute on a page of their own, with import and export as a CSV or text file. They stay when you uninstall.
- The list of countries with duties included keeps itself up to date. Each country can be disabled on a page of its own.
- Several boxes, a handling fee, tax, and stores in another currency.
- Admin page with the keys, the sign-in, a form to try a price, and the last prices at checkout.
- All page text is in language files.
