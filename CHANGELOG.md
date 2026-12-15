# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-12-15

### Changed
- The README says that both providers answer decisions only and that AI Models leaves them out of its writing and conversation provider lists.

## [1.0.0] - 2026-11-30

### Added
- The `systemone` protocol for `hryvinskyi/magento2-llm`: typed questions answered as decisions (`POST <endpoint>/v1/systemone`), kept within the service's bounds and split into several requests when needed.
- The providers Jev (`https://jev-ai.pro/api`, default model `jev-latest`) and a custom typed-question endpoint the merchant sets.
- A connection test that sends one yes/no question over a one-word state.
- Admin wording in `en_US` and 25 more locales, machine-translated.
