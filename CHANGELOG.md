# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0] - 2027-01-01

### Changed

- Order SMS are sent by the Magento cron job, within about one minute. The checkout no longer waits for the SMS. When cron does not run, the SMS is sent at once, as before.
- New limits. The SMS log shows an SMS that was not sent as Skipped, with the reason:
  - One customer number gets at most 10 SMS in one hour, so that nobody can use up your credits. Admin alerts are not counted.
  - An SMS that waited in the queue for more than one hour is not sent, because its news is old.
  - When cron does not run and kwtSMS does not answer, the next SMS of the same page request are not sent, so that the shopper does not wait again.
- A notice shows on all admin pages when kwtSMS refuses the saved API username or API password.
- The texts of the kwtSMS error codes match the API documentation.
- Old SMS log entries are deleted every day.

### Fixed

- Bug fixes.

## [1.2.0] - 2026-12-29

### Changed

- Names in SMS are sent without links and are cut to 30 characters.
- The Login button checks the username and password in the form, before you save them.
- All admin texts of the module are in Arabic, for the ar_KW and ar_SA locales.
- SMS log: "Clear All Logs" is a button on the page.
- kwtSMS error codes say what to do next.
- New setting: how many days the SMS log is kept.
- Settings of a store view are used for the orders of that store view.
- The search box of the SMS log finds phone numbers and message text.
- Uninstall with --remove-data removes the settings and tables. Run setup:upgrade after the update.
- The low stock SMS is sent once for each product, until the product is restocked, for at most 20 products a day.

### Fixed

- Bug fixes.

## [1.1.3] - 2026-12-20

### Changed

- Error code ERR037 (HTTPS required).
- Arabic: Sender ID wording matches the kwtSMS portal.
- Admin page colours are CSS variables (--kwtsms-*) with the old light colours as fallback; a dark admin theme can set them.

### Fixed

- Decimal credit values from the kwtSMS API are kept (balance, credits charged, SMS log); before, a balance of 44.5 was saved as 44. Run setup:upgrade after the update to change the log column.

## [1.1.2] - 2026-11-12

- Bug fixes.

## [1.1.1] - 2026-11-11

- Bug fixes.
- Changed: supports PHP 8.5.

## [1.1.0] - 2026-11-07

### Added
- LICENSE file (OSL-3.0).
- Integration name and version sent with requests.

## [1.0.0] - 2026-03-16

- Initial release.
