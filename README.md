![alt tag](https://raw.githubusercontent.com/tripal/tripal/7.x-3.x/tripal/theme/images/tripal_logo.png)

# Tripal 4 (Drupal 11)

## Compatibility

![Target Drupal Version 11.5.x](https://img.shields.io/badge/Target%20Drupal%20Version-11.5.x-informational)

Tested on ![PostgreSQL 15](https://img.shields.io/badge/PostreSQL-15-success) - ![PostgreSQL 19](https://img.shields.io/badge/PostreSQL-19-success)

The following table proves the compatibility for the current development version of Tripal.

| Drupal      | 11.4.x              | 11.5.x              | 12.0.x              |
|-------------|---------------------|---------------------|---------------------|
| **PHP 8.3** | ![Grid83-114-Badge] | ![Grid83-115-Badge] |                     |
| **PHP 8.4** | ![Grid84-114-Badge] | ![Grid84-115-Badge] |                     |
| **PHP 8.5** | ![Grid85-114-Badge] | ![Grid85-115-Badge] | ![Grid85-120-Badge] |
| **PHP 8.6** |                     |                     |                     |

[Grid83-114-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.3_D11_4x.yml/badge.svg
[Grid84-114-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.4_D11_4x.yml/badge.svg
[Grid85-114-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.5_D11_4x.yml/badge.svg

[Grid83-115-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.3_D11_5x.yml/badge.svg
[Grid84-115-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.4_D11_5x.yml/badge.svg
[Grid85-115-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.5_D11_5x.yml/badge.svg

[Grid85-120-Badge]: https://github.com/tripal/tripal/actions/workflows/MAIN-phpunit-php8.5_D12_0x.yml/badge.svg

### Code Coverage

This project uses QLTY Cloud to determine the quality of our codebase and the coverage of our test suite. Compatibility above is based on passing of this test suite.

[![Code Coverage](https://qlty.sh/gh/tripal/projects/tripal/coverage.svg)](https://qlty.sh/gh/tripal/projects/tripal)

[![Maintainability](https://qlty.sh/gh/tripal/projects/tripal/maintainability.svg)](https://qlty.sh/gh/tripal/projects/tripal)

### Compatibility of past Tripal versions

**NOTE: We currently recommend running the most recent development version when developing your production sites.**

| Tripal     | Drupal              | PHP         | PostgreSQL |
|------------|---------------------|-------------|------------|
| 4.0-alpha1 | >=9.2 <=10.0        | >=8.0 <=8.1 | >=13 <=16  |
| 4.0-alpha2 | >=10.0 <= 10.1      | >=8.1 <=8.2 | >=13 <=16  |
| 4.0-alpha3 | >=10.4 <= 11.2      | >=8.1 <=8.3 | >=13 <=17  |
| 4.0-alpha4 | >=10.5 <= 11.3      | >=8.2 <=8.5 | >=14 <=18  |
| 4.0-dev    | >=11.4 <= 12.x.dev  | >=8.2 <=8.5 | >=15 <=19  |

## Current Timeline

### Required for Tripal 4.alpha5 Release

- Display suite / page work (partially complete; needs default layouts for existing content types + auto application).
- Search via Views (partially complete; waiting on default views for existing content types PR #2468)

## How to get involved!

This upgrade to Drupal 11 is a community effort. As such, we NEED YOUR HELP!

  - To get involved, please join [our Tripal Slack](http://tripal.info/join/slack) and comment in the #core-dev channel.
    - Alternatively, feel free to contact Lacey-Anne Sanderson through Slack direct message.
    - We can use help both with programming, documentation, outreach and welcome all individuals from all backgrounds!
  - We prefer [automated testing](https://tripaldoc.readthedocs.io/en/latest/dev_guide/testing.html) for all Pull Requests (PRs) and are happy to guide you through the process!
    - Just comment on the issue if you need help designing tests
    - If you need help implementing tests see our [documentation](https://tripaldoc.readthedocs.io/en/latest/dev_guide/testing.html)
  - If more documentation would be helpful, [please create an issue here](https://github.com/tripal/tripal_doc/issues) and we'll add it.

## Documentation

[Documentation for Tripal 4 has begun on ReadtheDocs](https://tripaldoc.readthedocs.io/en/latest/dev_guide.html).

  - [Installation](https://tripaldoc.readthedocs.io/en/latest/install.html)
  - [Automated Testing](https://tripaldoc.readthedocs.io/en/latest/dev_guide/testing.html)
  - [Developer Guide](https://tripaldoc.readthedocs.io/en/latest/dev_guide.html)
  - [Contribution Guide](https://tripaldoc.readthedocs.io/en/latest/contributing.html)

## Tripal Docker

Tripal Docker is currently focused on Development and Automated Testing. There will be a production focused Tripal Docker soon and if you're interested in helping or providing tips -please join us on our Slack channel!

For more information about how to use our fully functional development docker, see [our documentation on ReadtheDocs!](https://tripaldoc.readthedocs.io/en/latest/install/docker.html)
