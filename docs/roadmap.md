# Laravel IAM Development Roadmap

## Release scope freeze

Established: 2026-12-23

The current release focuses on:

- Migration ownership safety.
- Authorization boundary security.
- Canonical permission integrity.
- Independent scoped role assignments.
- Transaction rollback integrity.
- Database-level assignment uniqueness.
- Database-level role-permission uniqueness.
- MariaDB integration acceptance.
- Upgrade documentation and release validation.

Additional features are deferred to subsequent releases.

## Future improvement backlog

| ID | Improvement | Priority | Status |
|---|---|---|---|
| IAM-FUT-001 | Laravel 10-13 compatibility matrix | High | Planned |
| IAM-FUT-002 | Multi-engine database integration matrix | High | Planned |
| IAM-FUT-003 | Concurrent assignment and permission synchronization hardening | High | Planned |
| IAM-FUT-004 | Legacy upgrade diagnostic command | High | Planned |
| IAM-FUT-005 | Management API mutation concurrency protection | High | Planned |
| IAM-FUT-006 | Sanctum and route-cache acceptance | High | Planned |
| IAM-FUT-007 | Authorization query and N+1 optimization | Medium | Planned |
| IAM-FUT-008 | Permission caching and reliable invalidation | Medium | Planned |
| IAM-FUT-009 | Scope lifecycle and ownership contracts | Medium | Planned |
| IAM-FUT-010 | Configurable user model, table and primary-key compatibility | Medium | Planned |
| IAM-FUT-011 | Role and permission management audit trail | Medium | Planned |
| IAM-FUT-012 | Authorization diagnostics and permission explanation | Medium | Planned |
| IAM-FUT-013 | Management API pagination and filtering | Medium | Planned |
| IAM-FUT-014 | Idempotent example seeders | Low | Planned |
| IAM-FUT-015 | Custom database table-prefix compatibility | Medium | Planned |
| IAM-FUT-016 | CI automation, coverage and release validation | High | Planned |

## Engineering principles

- Secure by default.
- Deny invalid authorization requests.
- Preserve host application data.
- Never silently delete inconsistent legacy records.
- Maintain independent scope boundaries.
- Prefer readable, maintainable implementations.
- Verify database-specific behavior on actual engines.
- Document breaking changes explicitly.
- Require regression tests for security corrections.
- Introduce performance optimizations only after measurement.
- Avoid unnecessary dependencies and architectural complexity.

## Release policy

Known security and data-integrity defects must be evaluated
before release and must not be deferred solely because of
schedule pressure.

Unverified compatibility must be documented accurately.

Future improvements should be tracked as individual GitHub
issues with acceptance criteria before implementation.

## Real-world integration

Polar Customer Feedback Software is the next planned
application integration using Laravel 12 and MariaDB 10.11.

Integration findings should inform future package improvements
without introducing application-specific dependencies into IAM.
