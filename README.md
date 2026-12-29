# GlobalPost Shipping for Zen Cart

![GlobalPostShipping](https://socialify.git.ci/CcMarc/GlobalPostShipping/image?custom_description=Live+GlobalPost+prices+at+checkout+for+international+orders%2C+and+labels+from+the+order+page&description=1&font=Inter&forks=1&issues=1&language=1&name=1&owner=0&pattern=Signal&pulls=1&stargazers=1&theme=Auto)

[![Version](https://badgen.net/badge/version/v1.0.0/0e8a16)](https://github.com/CcMarc/GlobalPostShipping/blob/main/CHANGELOG.md) [![PHP](https://badgen.net/badge/php/8.0%2B/777BB4)](https://www.php.net/)
[![Zen Cart](https://badgen.net/badge/zen%20cart/2.1.0%2B/F6851F)](https://www.zen-cart.com/)
[![License](https://badgen.net/badge/license/GPL-2.0/blue)](https://www.zen-cart.com/license/2_0.txt)
[![Last Commit](https://badgen.net/github/last-commit/CcMarc/GlobalPostShipping/main)](https://github.com/CcMarc/GlobalPostShipping/commits/main)
[![Release](https://badgen.net/github/release/CcMarc/GlobalPostShipping)](https://github.com/CcMarc/GlobalPostShipping/releases/latest)

> [!NOTE]
> Not released yet. The plugin is still being tested with real Stamps.com
> prices. The first release will be on the Releases page.

Live GlobalPost prices at checkout for orders that leave the United States,
the labels for them from the order page, and the SCAN form at the end of the
day. Where GlobalPost sells it that way, the duties and taxes are already in
the price, and nothing is due at the door.

GlobalPost is the international carrier behind Stamps.com and Endicia. This
plugin uses the account you already have there. An international customer pays
what the label costs, and you print it without leaving your store's admin.

## How it presents

- **Checkout**: a line such as "International Shipping: GlobalPost Plus, 5 to 8
  business days, Duties and Taxes Included". In countries where GlobalPost
  does not include them, you can offer GlobalPost Standard and Economy.
- **International only**: customers with an address in the United States never
  see it.
- **Instead of USPS**: customers would take both for the same post office.
  Where GlobalPost has a price,
  [USPS Shipping (RESTful)](https://github.com/retched/ZC-USPSRestful) steps
  aside. Everywhere else it works as before. You choose which modules step
  aside, or none. Modules that you install later join that list by themselves,
  a USPS one with its tick.
- **When GlobalPost has no price** or Stamps.com does not answer in the time
  you set, your other shipping methods show as usual.
- **HS codes**: one for every product in the settings, and a page of their
  own for products that differ, by product, category or attribute. Import and
  export for stores with thousands of them.
- **Countries**: a list that keeps itself up to date, with a switch for each
  country.
- **Labels**: a button on every order that goes abroad. It opens a form with
  the address, the box and the customs form filled in already. One click
  prints the label and sends the tracking number to the customer.
- **End of day**: a button for the SCAN form, one barcode for all USPS
  packages of the day, no matter where you printed their labels.
- **Admin**: one entry under Tools with the keys, the sign-in, a form to try
  a price, the last prices customers were shown, the HS codes, the countries,
  the labels and the SCAN form. The settings are where Zen Cart has them,
  under Modules > Shipping.

![Checkout in a country with duties included](images/checkout.png)

![Checkout in another country](images/checkout-standard.png)

![The label for an order](images/label.png)

![The end of the day](images/end-of-day.png)

![The admin page](images/console.png)

![The HS codes](images/hs-codes.png)

![The countries](images/countries.png)

## Requirements

- Zen Cart 2.1.0 or later (see [Compatibility](#compatibility))
- PHP 8.0 or later with the cURL and OpenSSL extensions
- A Stamps.com or Endicia account with GlobalPost
- A client ID and client secret from Stamps.com, see below

## Install

As with any plugin, install on a development or staging copy of your store
first.

1. Upload the `zc_plugins/GlobalPostShipping/` folder into your store's
   `zc_plugins/` directory.
2. Admin > Modules > Plugin Manager > GlobalPost Shipping > Install.
3. Admin > Modules > Shipping > GlobalPost > Install, and look through the
   settings. "What you sell, for customs" and "HS code" matter most.
4. Connect it to Stamps.com, see below.

The installer creates eight tables and registers the admin pages. It writes no
store file. Checkout stays as it is until you are signed in.

## Upgrade

Upload the new version folder beside the installed one and use **Upgrade** in
Plugin Manager. The settings, the HS codes, the keys and the sign-in are kept.

## Connect it to Stamps.com

1. Open Admin > Tools > GlobalPost Shipping and copy the **return address**.
2. Register as a developer at [developer.stamps.com](https://developer.stamps.com/)
   and ask their developer support for a client ID (they also call it
   integration ID) and a client secret. Send them your return address. They
   call it redirect URI.
3. Enter both on the admin page and press **Sign in to Stamps.com**. You sign
   in on their own page. Your password never reaches your store.
4. Press **Get price** to see a price with its duties.

The sign-in renews itself, also on days without an order from abroad (whenever
you use your admin). If Stamps.com ever ends it, you get one email, and checkout
goes on with your other shipping methods until you sign in again.

Stamps.com also has a free test system with keys of its own. Use it on the
**Test account** tab, and choose the Test account in the settings while you
try it. Its prices are not real.

## Services

| Service | Duties and taxes | Delivery | Where |
| ------- | ---------------- | -------- | ----- |
| Plus, Duties and Taxes Included | in the price | 5 to 8 business days, Canada 3 to 5 | European Union (not Slovakia yet), Canada, Hong Kong, Israel, New Zealand, and what GlobalPost adds |
| Standard | the customer pays on delivery | 6 to 10 business days | more than 200 countries |
| Economy, for light packages | the customer pays on delivery | 7 to 14 business days | more than 200 countries |

The days come from Stamps.com with each price. Only the first service is on when
you install. The words "Duties and Taxes Included" appear only when the answer
from Stamps.com lists the duties as part of the price. If it does not, the
service is not offered.

Standard and Economy, once you tick them, are offered in the countries where
the duties are not included. That way nobody takes the lower price in a country
with duties included and then gets a bill at the door. If your customers should
have the choice there too, set **Where to offer Standard and Economy** to
Everywhere.

Plus takes packages of up to 66 lb, 3 cubic feet (18 x 18 x 16 inches, for
example), 38 inches and $2,500. When it has no price for a package to one of its
countries, the customer sees your other shipping methods.

GlobalPost Plus also exists without prepaid duties. GlobalPost bills those to
you later, so this plugin does not offer it.

## Countries

You keep no list of countries with duties included. The plugin starts with
the 30 that had it in December 2026. When a customer from any other country
checks out, it asks for a price with duties. If there is one, that country is
on the list from then on, and the admin page marks it as new. If not, the
customer sees Standard and Economy if you offer them, or your other shipping
methods, and the plugin asks again after a week. A country that is refused on
five different days leaves the list, until it works again.

The **Countries** tab shows every country, with a switch for each. In a
disabled country, customers get no GlobalPost at all and see your other
shipping methods. To stop selling to a country altogether, use Zen Cart's own
list under Locations / Taxes > Countries.

The United States, Puerto Rico and its other territories have no switch. They
get domestic mail, so GlobalPost is never offered there.

## Boxes and goods

- **Boxes**: a box module such as Shipping Boxes Manager tells the plugin
  which boxes an order needs. Without one, it uses Zen Cart's own number of
  boxes and weight, with the box size from the settings.
- **Box sizes matter**: Plus goes by the weight or by the size (length x width
  x height / 166), whichever is more. Give your box module the sizes you
  really use, or set the size you use most. "Last prices at checkout" on the
  admin page names the box each price went by.
- **Goods**: duties depend on the value, the HS code (the customs tariff
  number) and the country of origin. The settings hold them for every product.
  Without an HS code there is no price with duties.

The label form starts with the same boxes, values and HS codes. Keep them, and
the label costs what the customer paid.

## Labels

Open an order that goes abroad and press **GlobalPost label**. Check the form,
change what you like, and press **Print label**. The label is paid from the
balance of your Stamps.com account.

- **The price** is there before you buy, and it follows every change. If
  Stamps.com has another one by the time you press the button, you see that
  first.
- **After printing**, the tracking number is in the history of the order, with
  a link to the tracking page. The customer gets it by email, and the order a
  new status, as you set it.
- **Several boxes**: each gets its own label.
- **Print sample** is for trying your printer. It costs nothing and is not
  valid for shipping.
- **Paper**: 4 x 6 inches for a label printer, or Letter. It is in the
  settings, with the order status, the email and the tracking page.

An order that was placed with another shipping method can go by GlobalPost
too. The form tells you when that customer has paid for duties and taxes
included, and when the items of an order were changed after checkout.

The **Labels** tab lists every label with its cost. There, and behind the
button on the order, you can print one again or void it. Stamps.com decides
how long each is possible.

If the connection breaks while a label is made, the list says **no answer
yet**. Press **Ask again**: if the label was made, you get it, and it is not
paid for twice.

## End of day

The **End of day** tab makes the SCAN form: one sheet with one barcode for all
USPS packages of a day. The carrier scans it instead of every package.

Press **Print SCAN form** when the labels of the day are done. Stamps.com
collects them itself: every label on your account with this ship date and ZIP
code, whether you printed it here, at stamps.com or in other software.

- **On the same day**: there is no form for a day that is over. Make it before
  9 pm.
- **Void first**: a label that is on a form cannot be refunded any more.
- **More labels later**: another form for the same day takes only the ones
  that are not on a form yet.
- **Print again** gives you the same form for 30 days.

If the connection breaks while a form is made, **Ask again** works here too.

A program of your own can fetch the forms of a day as well, see
[For plugin authors](#for-plugin-authors).

Admins with a profile of their own need **GlobalPost Shipping, labels** and
**GlobalPost Shipping, end of day** ticked under Admins > Admin Profiles.

## HS codes

If one HS code covers everything you sell, enter it in the settings and you
are done. It is taken over from the USPS module when that has one.

Products that differ get theirs on the **HS codes** tab of the admin page. A
button in the settings leads there. A code can be for:

- **a product**
- **a category**, with those below it
- **an attribute**, such as Material: Wool, for every product that has it
- a product or a category, but only with a certain attribute

You pick them from your store's own lists. Each line shows how many active
products it takes in, and the IDs. If two codes fit, the attribute goes before
the product, the product before the category, and last comes the one from the
settings.

**Look up a code** opens the free search of the U.S. Census Bureau: describe
the product, and it leads you to the code. The first 6 digits are the same in
every country.

An order with two HS codes has two customs lines. Some countries charge a flat
duty for each.

### Many products

Under **Import and export**, download all your products as a CSV file, fill in
the column `hs_code` in a spreadsheet, and upload it again as a CSV or text
file. The columns:

| Column | |
| ------ | --- |
| `product_id` or `model` | the product |
| `category_id` | or a category |
| `attribute` | or an attribute, such as `Material: Wool`, also together with one of the others |
| `hs_code` | 6 digits or more. A row without one changes nothing |
| `made_in` | two-letter country code, empty for the one from the settings |
| `description` | for customs, empty for the product's name |

Rows that fit nothing in your store are named after the upload, and all others
are saved. "Products without their own" in the list shows what is left.

## Data and privacy

For a price at checkout, Stamps.com gets the city, province, postal code and
country of the delivery address, the boxes, and the goods as described above.
The customer's name, street, phone number and email go there only with the
label, and for its price on the label page.

The plugin stores no label file. Its list of labels has the order number, the
tracking number, the service, the size, the cost and the admin who made it. A
copy of each SCAN form stays for 30 days. It has your address and the number
of packages, but no customers.

The client secret and the sign-in are stored encrypted. The key is made from
the database password in `configure.php`, so a copy of the database alone
does not give them away. After a change of that password, enter the keys and
sign in again. A copy of your database on another server, such as a staging
store, does not use your live sign-in: sign in there separately.

Eight tables: `globalpost_accounts`, `globalpost_codes`, `globalpost_countries`,
`globalpost_disabled`, `globalpost_forms` (the SCAN forms),
`globalpost_labels`, `globalpost_orders` (the service and the boxes of each
GlobalPost order), and `globalpost_log`, the prices of the last 90 days with
country, weight and value, without names or addresses.

## For plugin authors

- `NOTIFY_GLOBALPOST_BOXES` (`$order`, `&$boxes`): the boxes of an order, each
  with `weight` in pounds and `length`, `width` and `height` in inches.
- `NOTIFY_GLOBALPOST_GOODS` (`$order`, `&$lines`): the goods, each with
  `product` (ID), `description`, `value` in US dollars, `weight` in pounds,
  `hs_code` and `origin`. Use it when your store keeps HS codes elsewhere.
- `NOTIFY_SHIPPING_GLOBALPOST_UPDATE_STATUS` (`[]`, `&$enabled`): switch the
  module off for an order.
- `NOTIFY_GLOBALPOST_LABEL_DRAFT` (`$order`, `&$draft`): what the label form
  starts with, for example another reference number.
- `NOTIFY_GLOBALPOST_LABEL_REQUEST` (`$shipment`, `&$request`): the request
  for a label, before it goes to Stamps.com.
- `NOTIFY_GLOBALPOST_LABEL_MADE` and `NOTIFY_GLOBALPOST_LABEL_VOIDED`
  (`$label`): the label with `orders_id`, `tracking`, `service`, `cost` and
  `account` (live or test). Use them to pass the tracking number on.
- `NOTIFY_GLOBALPOST_REQUEST` (`['method', 'path']`, `&$refusal`): every
  request to Stamps.com. It is not sent when you put a reason into `$refusal`.
- `globalpost_duties_countries()`: the two-letter codes of the countries where
  checkout includes duties and taxes right now, for a shipping information
  page of your own.
- `globalpost_replaces('uspsr', 'DE')`: whether GlobalPost stands in for that
  shipping module in that country right now.
- `globalpost_is_signed_in()`: whether the store is signed in to Stamps.com.
- `globalpost_scan_forms('2026-12-29', 'Warehouse')`: the SCAN forms of that
  day with their PDF files, for a program of yours that closes the day. Labels
  that are not on a form yet get one first. The name is what the End of day
  tab shows as "Printed by". The function belongs to the storefront side.

## Compatibility

| Zen Cart | Status |
| -------- | ------ |
| 2.2.3 | Developed and tested here |
| 2.1.0, 2.1.1, 2.2.2 | Tested on development stores |
| 2.2.0, 2.2.1 | Should work, not tested separately |
| 2.0.x and earlier | Not supported. On 2.0.x the installer stops with a message |

It works with PHP 8.0 to 8.6. The storefront needs no template files.

## Translations

All page text lives in language files, in
`zc_plugins/GlobalPostShipping/v1.0.0/`:

- `catalog/includes/languages/english/modules/shipping/lang.globalpost.php`:
  the services at checkout, the messages about a price and the email.
- `catalog/includes/languages/english/lang.globalpost_connect.php`: the page
  after the sign-in.
- `admin/includes/languages/english/lang.globalpost_console.php`,
  `lang.globalpost_codes.php`, `lang.globalpost_countries.php`,
  `lang.globalpost_labels.php` and `lang.globalpost_forms.php`: the admin
  pages.
- `admin/includes/languages/english/extra_definitions/`: the menu entry, the
  settings, words that several pages share, and the name and description shown
  in Plugin Manager.

The installer's messages are in `Installer/languages/english/main.php`.

To translate, copy the files to a folder for your language beside the
`english` folder, keeping the same layout, and translate the values. The keys
stay as they are. Strings that build sentences are sprintf templates with the
punctuation inside the value, so word order is fully yours.

Contributed language files are welcome. Open a pull request and they will ship
with the plugin.

## Uninstall

Plugin Manager > Un-Install removes the settings, the keys, the sign-in, the
list of countries, the SCAN forms and the admin pages. No store file is
touched.

Your HS codes and the list of your labels stay, so they are there again after
another install. If you remove the plugin for good, delete the tables
`globalpost_codes` and `globalpost_labels` (with your table prefix, if you use
one).

## Support

This plugin is provided as is, on a best effort basis. There is no guaranteed
support or response time.

- Questions and general help:
  [GitHub issues](https://github.com/CcMarc/GlobalPostShipping/issues).

## Disclaimer

Provided as is, without warranty of any kind, under the GPL (see the license
link below). Shipping prices touch every order that leaves the United States,
so test on a development or staging copy before installing on a live store.
You are responsible for your own store, its data and its backups.

GlobalPost, Stamps.com and Endicia are names of their owners. This plugin is
not made or endorsed by them.

## License

GNU General Public License v2.0, see [LICENSE](LICENSE) and
https://www.zen-cart.com/license/2_0.txt
