<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/readme-header-dark.png">
  <img alt="kwtSMS: SMS gateway for Kuwait" src=".github/assets/readme-header-light.png">
</picture>

# kwtSMS for Magento 2

[![Magento](https://img.shields.io/badge/Magento-2.4.7%2B-orange.svg)](https://github.com/magento/magento2)
[![PHP](https://img.shields.io/badge/PHP-8.2%20%7C%208.3%20%7C%208.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](https://php.net)
[![Release](https://img.shields.io/github/v/release/kwtsms/kwtsms-magento)](https://github.com/kwtsms/kwtsms-magento/releases)
[![License: OSL-3.0](https://img.shields.io/badge/License-OSL--3.0-green.svg)](https://opensource.org/license/osl-3-0)
[![CodeQL](https://github.com/kwtsms/kwtsms-magento/actions/workflows/codeql.yml/badge.svg)](https://github.com/kwtsms/kwtsms-magento/actions/workflows/codeql.yml)

Send order updates to your customers and alerts to your admins from Adobe Commerce (Magento 2), through kwtSMS, the
Kuwaiti SMS gateway. Free, and listed on the Adobe Commerce Marketplace.

All kwtSMS integrations: [kwtsms.com/integrations](https://www.kwtsms.com/integrations/)

kwtSMS delivers to Zain, Ooredoo, STC and Virgin in Kuwait and to more than 200 countries, with your own Sender ID,
free API testing and credits that do not expire.

## Features

**Customer SMS**
- New order, status change, shipment, invoice, refund and cancellation.
- Welcome message on registration.

**Admin alerts**
- New order, new customer and low stock. The low stock check runs once a day and sends at most 20 products a day, one SMS for each.

**Admin**
- English and Arabic templates with placeholders.
- SMS log as a searchable admin grid with export.
- Dashboard: SMS statistics, balance and connection status.
- Test mode: messages are queued on kwtSMS and not delivered.
- Phone validation with rules for more than 90 countries and Arabic digit conversion.
- Daily cron sync of balance, Sender IDs and coverage.

## Requirements

- Magento Open Source or Adobe Commerce 2.4.7 or later, PHP 8.2 to 8.5.
- A kwtSMS account (free test account, no papers): https://www.kwtsms.com/cportal/signup/?utm_source=magento&utm_medium=readme&utm_campaign=integrations

## Installation

### With Composer (Adobe Commerce Marketplace)

1. Get the free extension from the
   [Adobe Commerce Marketplace](https://commercemarketplace.adobe.com/kwtsms-module-sms-integration.html).
2. Use the access keys of the same Marketplace account for `repo.magento.com`
   ([how to get them](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/prerequisites/authentication-keys)).
3. Run in your Magento folder:

```bash
composer require kwtsms/module-sms-integration
bin/magento module:enable KwtSms_SmsIntegration
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

### Manual (GitHub)

1. Download the [latest release](https://github.com/kwtsms/kwtsms-magento/releases/latest) and copy `src/SmsIntegration/` to `app/code/KwtSms/SmsIntegration/`.
2. Run the same `bin/magento` commands as above, from `module:enable` on.

## Setup

1. Go to **Stores > Configuration > kwtSMS > Gateway Settings**.
2. Enter the API username and password of your kwtSMS account (not your mobile number) and click **Login**.
3. Choose your Sender ID, keep test mode on for a first try, and enable the module.
4. Place a test order, check the SMS log, then turn test mode off.

Test mode messages are not delivered, but their credits are held until you delete them from the Sending Queue in your
kwtSMS account.

## When an SMS is not sent

Magento cron sends the order SMS within about one minute. When cron does not run, the SMS is sent at once. In three
cases the module does not send an SMS. The SMS log shows it as **Skipped**, with the reason:

| Case | Reason for the limit |
|---|---|
| The customer number got 10 SMS in the last hour. Admin alerts are not counted. | Nobody can use up your credits with many orders. |
| The SMS waited in the queue for more than one hour, for example because cron stopped. | The news in it is old. |
| Cron does not run, and kwtSMS did not answer the SMS before it in the same page request. | The shopper does not wait a second time. |

A skipped SMS is not sent later.

## Arabic

Every template comes in English and Arabic and the admin screens are translated (`i18n/ar_SA.csv`, `i18n/ar_KW.csv`). Arabic SMS are
sent as Unicode: one SMS page holds 70 Arabic characters, against 160 English ones.

## FAQ

**Which username do I use?** The API username and password of your kwtSMS account, not your mobile number.

**Why do test messages not arrive?** Test mode queues messages without delivering them. Turn it off in the settings.

**What is a Sender ID?** The name shown as the sender on the phone. See the
[Sender ID help](https://www.kwtsms.com/sender-id-help.html).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Support

Help: https://www.kwtsms.com/support.html | FAQ: https://www.kwtsms.com/faq/ |
API: [developers](https://www.kwtsms.com/developers.html), [API reference](https://www.kwtsms.com/api-documentation.html) |
[Issues](https://github.com/kwtsms/kwtsms-magento/issues)

## Security

See [SECURITY.md](SECURITY.md).

## License

OSL-3.0, (c) kwtSMS (BoxLink Center). See https://opensource.org/license/osl-3-0.
