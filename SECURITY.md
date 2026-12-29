# Security Policy

GlobalPost Shipping keeps a store's sign-in to its Stamps.com account, so
security reports get priority over every other kind of issue.

## Reporting a vulnerability

Please do NOT open a public GitHub issue for anything security related.

Report privately via **GitHub's private vulnerability reporting** on this
repository (Security tab > Report a vulnerability). Include the plugin
version, your Zen Cart and PHP versions, and reproduction steps if you
have them.

You will get an acknowledgement, and a fix or a considered response
before any public disclosure. Please allow a reasonable disclosure
window. This project is maintained on a best effort basis.

## Supported versions

| Version | Supported |
| ------- | --------- |
| Latest release | Yes |
| Older releases | Upgrade to the latest release first |

## Scope notes

- The client secret and the sign-in are stored encrypted. The key is made
  from the database password in `configure.php`, so a copy of the database
  alone does not give them away. Somebody who can read both can decrypt them.
- A label is paid from the store's balance at Stamps.com. Only an admin with
  access to the labels page can make one, never the storefront, and only for a
  price that the page has shown.
- For a price at checkout, Stamps.com gets the city, province, postal code and
  country of the delivery address. The customer's name, street, phone number
  and email go there only with a label, and for its price on the label page.
