# Changelog

All notable changes to `paynexus/laravel-paynexus` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2024-05-21

### Breaking Changes
- **Removed**: Refund functionality (`refund()` method, `RefundProcessed` event)
- **Changed**: Filament integration is now opt-in (requires explicit configuration)
- **Changed**: Configuration validation now throws exceptions for invalid settings

### Added
- **Enhanced**: Better error handling with specific exception types
- **Enhanced**: Configuration validation on service provider registration
- **Enhanced**: Comprehensive troubleshooting documentation
- **Enhanced**: Separate FilamentServiceProvider for better modularity
- **Added**: Detailed configuration options documentation
- **Added**: Upgrade guide for v1.x to v2.x migrations

### Changed
- **Improved**: Error messages are more descriptive and helpful
- **Improved**: Better separation of concerns in service providers
- **Improved**: Updated composer.json metadata for better distribution
- **Improved**: Enhanced README with installation variants

### Fixed
- **Fixed**: Better handling of API connection errors
- **Fixed**: Improved webhook signature verification logging

## [1.0.0] - 2024-XX-XX

### Added
- Initial release with M-Pesa STK Push support
- Payment page generation
- Webhook handling
- Filament admin panel integration
- Blade components
- Basic configuration options
