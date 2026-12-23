# IAM Permission Contract

## Canonical permission slugs

Permissions use the following structure:

    resource.action

Resources may contain multiple dot-separated segments.
The final dot separates the resource from the action.

Examples:

- invoice.approve
- feedback.report.export
- catalog.product.update
- approval.finance.approve

Slugs must use lowercase ASCII letters, digits, underscores,
hyphens and valid dot separators. Each non-wildcard segment
must begin with an ASCII letter or digit.

The maximum slug length is 255 characters.

## Authorization matching

A request for `feedback.report.export` may be authorized by:

- feedback.report.export
- feedback.report.*
- feedback.report.manage
- *.export
- *.*
- An applicable full-access role

Parent resource permissions do not automatically grant
access to nested resources.

The following grants do not authorize that request:

- feedback.*
- feedback.manage
- feedback.submission.*
- *.report

Wildcard slugs are stored grants, not concrete authorization
requests.

Malformed slugs, bare abilities and wildcard authorization
requests are denied by IAM, including for full-access roles.

Explicit native Laravel Gates and policies retain their
independent authorization behavior.

## Persistence

The Permission Eloquent model derives resource and action
metadata from the canonical slug during saving.

Existing custom display names are preserved.

Direct SQL and bulk query updates bypass Eloquent model
events and must not be treated as validated writes.

## Synchronization

The iam:sync-permissions command:

- Validates all registered permission combinations before writes.
- Creates missing permissions using their canonical slugs.
- Preserves existing permission IDs, metadata and role mappings.
- Uses the Permission model connection for atomic transactions.
- Rolls back synchronization writes on persistence failure.
- Detects non-exact slug matches caused by database collation.

The --dry-run option performs validation and previews changes
without writing permission records.

## Upgrade considerations

These authorization rules introduce breaking changes.

Before upgrading an existing installation:

1. Review stored permission slugs and derived metadata.
2. Identify malformed, uppercase and bare permission slugs.
3. Review nested resource permissions and wildcard grants.
4. Review grants whose meaning changes under final-dot parsing.
5. Review application calls that use bare IAM abilities.
6. Verify native Gate and policy behavior.
7. Run authorization regression tests against the target database.

In particular, action wildcards may match nested resources
differently from previous package versions.

Existing permission records are not automatically migrated,
normalized, deleted or merged by this implementation.

Do not automatically rewrite legacy grants without reviewing
their authorization impact.

## Database compatibility

Eloquent provides database-independent query construction.

Database collation, unique constraints, transaction isolation
and concurrency behavior still require engine-specific testing.

Workflow user resolution confirms SQL candidates using the
same PHP authorization rules as direct permission checks.

This prioritizes authorization correctness but introduces
additional queries per candidate.

The current package regression uses SQLite in-memory.
MariaDB 10.11.20 migration and database integrity acceptance
has also passed. Full authorization integration on MariaDB,
MySQL and PostgreSQL remains subject to separate verification.
