# Distribution Guide

This guide explains how to make the PayNexus Laravel plugin available for download through various channels.

## Option 1: Publish to Packagist (Composer)

### Prerequisites
- GitHub repository with the package code
- Composer account on Packagist
- Git tags for versioning

### Steps

1. **Create GitHub Repository**
   ```bash
   git init
   git add .
   git commit -m "Initial commit - PayNexus Laravel Plugin v2.0.0"
   git remote add origin https://github.com/MCBANKSKE/paynexus-laravel-plugin.git
   git push -u origin main
   ```

2. **Create Version Tags**
   ```bash
   git tag -a v2.0.0 -m "Release version 2.0.0"
   git push origin v2.0.0
   ```

3. **Submit to Packagist**
   - Visit https://packagist.org/packages/submit
   - Enter repository URL: `https://github.com/MCBANKSKE/paynexus-laravel-plugin`
   - Check the box to auto-update with GitHub hooks

4. **Verify Installation**
   ```bash
   composer require paynexus/laravel-paynexus
   ```

### Maintenance
- Create new tags for each release: `git tag v2.0.1 -m "Patch release"`
- Update CHANGELOG.md for each version
- Packagist will automatically update via GitHub hooks

## Option 2: Direct Download Distribution

### Create Distribution Archives

1. **Export Clean Package**
   ```bash
   git archive --format=zip --output=paynexus-laravel-paynexus-v2.0.0.zip v2.0.0
   git archive --format=tar.gz --output=paynexus-laravel-paynexus-v2.0.0.tar.gz v2.0.0
   ```

2. **Host Downloads**
   - Upload to website: `https://www.paynexus.co.ke/downloads/`
   - Create GitHub Releases: https://github.com/MCBANKSKE/paynexus-laravel-plugin/releases

3. **Manual Installation Instructions**
   ```bash
   # Download and extract
   wget https://www.paynexus.co.ke/downloads/paynexus-laravel-paynexus-v2.0.0.zip
   unzip paynexus-laravel-paynexus-v2.0.0.zip -d packages/paynexus/laravel-paynexus
   
   # Update composer.json manually
   "repositories": [
       {
           "type": "path",
           "url": "packages/paynexus/laravel-paynexus",
           "options": {
               "symlink": false
           }
       }
   ],
   
   # Install
   composer update
   ```

## Option 3: Private Package Repository

### Setup Private Composer Repository

1. **Create Satis Repository**
   ```bash
   composer create-project composer/satis paynexus-repo
   ```

2. **Configure satis.json**
   ```json
   {
       "name": "PayNexus Repository",
       "homepage": "https://packages.paynexus.co.ke",
       "repositories": [
           { "type": "vcs", "url": "https://github.com/MCBANKSKE/paynexus-laravel-plugin.git" }
       ],
       "require-all": true,
       "archive": {
           "directory": "dist",
           "format": "zip",
           "prefix-url": "https://packages.paynexus.co.ke"
       }
   }
   ```

3. **Build Repository**
   ```bash
   php bin/satis build satis.json web/
   ```

4. **Configure Users**
   ```json
   // In user's composer.json
   "repositories": [
       {
           "type": "composer",
           "url": "https://packages.paynexus.co.ke"
       }
   ]
   ```

## Version Management

### Semantic Versioning
- **Major**: Breaking changes (2.0.0, 3.0.0)
- **Minor**: New features (2.1.0, 2.2.0)
- **Patch**: Bug fixes (2.0.1, 2.0.2)

### Release Process
1. Update version in `composer.json`
2. Update `CHANGELOG.md`
3. Commit changes: `git commit -m "Release v2.0.1"`
4. Create tag: `git tag v2.0.1`
5. Push to GitHub: `git push && git push --tags`
6. Create GitHub Release with changelog
7. Update Packagist (automatic) or manual distribution

## Quality Assurance

### Pre-Release Checklist
- [ ] All tests pass
- [ ] Code follows PSR standards
- [ ] Documentation is up to date
- [ ] CHANGELOG.md updated
- [ ] Version numbers updated
- [ ] Installation tested in fresh Laravel project
- [ ] Filament integration tested (if applicable)
- [ ] Webhook functionality verified

### Testing Installation
```bash
# Test fresh installation
composer create-project laravel/laravel test-app
cd test-app
composer require paynexus/laravel-paynexus
# Test configuration and basic functionality
```

## Support Documentation

### Create Support Resources
1. **FAQ Page**: Common installation and configuration issues
2. **Video Tutorial**: Step-by-step installation guide
3. **Troubleshooting Guide**: Detailed error resolution steps
4. **Integration Examples**: Sample code for common use cases

### Community Support
- GitHub Issues for bug reports
- Documentation site for tutorials
- Email support for premium customers
- Discord/Slack community for discussions

## Marketing Materials

### Package Description
```
PayNexus Laravel Plugin - Accept M-Pesa payments seamlessly in your Laravel application. 
Features STK Push, payment pages, webhooks, and optional Filament admin integration. 
Built for Kenyan businesses with enterprise-grade security.
```

### Key Features
- ✅ M-Pesa STK Push integration
- ✅ Hosted payment pages
- ✅ Real-time webhooks
- ✅ Filament admin panel (optional)
- ✅ Blade components
- ✅ Comprehensive error handling
- ✅ Laravel 11+ support

### Installation Command
```bash
composer require paynexus/laravel-paynexus
```
