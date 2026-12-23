# Changelog

Notable changes to Laravel IAM are documented here.

## [2.0.0] - Unreleased

This major release focuses on authorization security,
migration ownership and database integrity.

### Breaking changes

- Package management routes are disabled by default.
- Management routes require host-controlled authorization.
- Automatic Laravel Gate integration is opt-in.
- Explicit host Gates take precedence over the IAM Gate bridge.
- Header-only scope selection is no longer supported.
- Permission slugs follow a canonical resource-action contract.
- Nested resources use final-dot parsing.
- Bare, malformed and wildcard authorization requests are denied.
- Role assignment synchronization affects only the requested scope.
- Package resource route names use the iam. prefix.

### Security

- Protect management endpoints with authentication and a host Gate.
- Exclude iam.manage from automatic IAM Gate authorization.
- Reject invalid scope identifiers.
- Preserve global and scoped authorization boundaries.
- Prevent IAM wildcard grants from overriding explicit host Gates.
- Protect system and hidden role-related management operations.
- Resolve permissions directly from the database to avoid stale grants.

### Added

- Package configuration for optional integrations.
- Canonical permission slug validation.
- Transactional permission synchronization.
- Accurate permission synchronization dry-run reporting.
- Independent global and scoped role assignments.
- Transactional role assignment mutations.
- Database uniqueness for role-permission mappings.
- Database uniqueness for global role assignments.
- Duplicate detection before new uniqueness migrations.
- Permission and scoped assignment contracts.
- Upgrade documentation and development roadmap.
- Authorization, migration and integrity regression coverage.

### Fixed

- Preserve the host users table during IAM migration rollback.
- Synchronize permissions by slug rather than display name.
- Preserve existing permission identities and role mappings.
- Derive permission resource and action metadata from canonical slugs.
- Prevent unintended assignment replacement across scopes.
- Restore previous assignments after failed synchronization.
- Preserve foreign key index support during MariaDB rollback.
- Reject duplicate global role assignments at the database level.

### Verification

- PHP 8.4.21.
- Laravel 12.78.0.
- PHPUnit 11.5.58.
- SQLite: 153 tests, 689 assertions.
- Zero PHPUnit deprecations.
- Zero reported Composer security advisories at acceptance.
- MariaDB 10.11.20 migration and integrity acceptance.
- Three independent-connection uniqueness scenarios.

Broader framework compatibility and service-level concurrency
remain subject to additional verification.

### Upgrade notes

Existing installations must review UPGRADING.md before
installing version 2.0.

No automatic cleanup or normalization of legacy permission
records is performed.

## Previous releases

See the repository's existing release tags for versions
1.0.2 and earlier.

### Dependency foundation

- Target PHP 8.4 and Laravel 12 for this release.
- Upgrade development tooling to Testbench 10 and PHPUnit 11.
- Refresh the Composer lock and require stable dependencies.
- Modernize ten PHPUnit test annotations using attributes.
- Defer Laravel 13 compatibility acceptance.
