---
schema: pathframe.plan/v2
change_id: social-feed-profiles
revision: 1
mode: high-risk
checkpoints:
  - id: CP01
    trigger: Before any production rollout or migration against persistent production data
    reason: Authentication and ownership schema changes can affect account access and live data.
    requires: human_approval
---

# Guest identity, social feed, and streak profile API

## Intent
Allow guests to create attributable posts and comments, convert to users while retaining token-linked content, expose a global timeline, and show a user's activity streak.

## Requirements
- Guests must obtain a server-issued identity token before creating posts/comments they may later claim; registered users can create both using user authentication.
- A guest can register as a user by proving possession of the guest token; all content linked to that guest identity becomes owned by the new user in one transaction.
- Users can log in with email/password to obtain a user bearer token for authenticated writes.
- Guest token issuance, registration, and login are rate-limited to reduce token abuse and credential guessing.
- The existing public read endpoints remain available; `GET /api/feed` returns a paginated global timeline containing posts from guest and user identities.
- A public user profile endpoint exposes the user's current consecutive activity-day streak. A calendar day counts when the user creates at least one post or comment; a missed day ends the current streak. Dates use the application timezone.
- Existing rows created before guest identities have no verifiable owner. They remain readable and cannot be claimed by matching a display name.
- Inputs and authorization are validated; tokens are never stored in plaintext and are not exposed in feed/profile responses.

## Design
Add Laravel Sanctum for user bearer tokens. Add a guest identity table with a hash of a high-entropy token returned only when issued, and nullable guest-identity/user ownership references on posts and comments. A small identity resolver for write endpoints accepts either a Sanctum user token or a guest token. Registration validates and consumes a guest token, creates the account, transfers linked post/comment ownership transactionally, and issues a user access token; login issues a token to an existing user after password validation. Apply named Laravel rate limits to guest token issuance, registration, and login with thresholds in configuration. Expose `POST /api/guest-identities`, `POST /api/register`, `POST /api/login`, `GET /api/feed`, and `GET /api/users/{user}`. Keep legacy author display names and existing read response fields. Add a global paginated feed ordered newest-first and a public profile response with current streak days and last active date, calculated from distinct post/comment activity dates. Do not add a follow graph, frontend, or moderation.

## Scope
- In scope: user registration/login and bearer authentication needed for writes, guest token issuance and use, ownership migration, post/comment user attribution, global feed and profile streak endpoints, configured auth rate limits, migrations, API resources, factories, and feature coverage.
- Out of scope: follows/private feeds, editing/deleting content, password reset/email verification, frontend, moderation, production deployment, and attempting to infer ownership of legacy guest rows.

## Risks
- **Account/content takeover:** a stolen guest token could claim all content linked to it. Store only a cryptographic hash, use high entropy, return it only at issuance, require it for registration, and consume/revoke it atomically.
- **Authentication exposure:** new user bearer tokens grant write identity. Use Sanctum token hashing and ensure tokens/passwords never appear in public resources or logs. Laravel Sanctum's current package metadata supports Illuminate 13, and Laravel 13 documents it for API token authentication.
- **Data migration:** ownership columns must be nullable and additive so existing posts/comments survive. Verify the upgrade retains all existing rows and down migration behavior is not used against production data.
- **Streak ambiguity/performance:** compute on distinct activity dates in the application timezone and cover same-day multiple actions, gaps, and guest-to-user conversion in tests; index owner/timestamp columns as appropriate.
- **Legacy ownership:** rows predating guest tokens cannot be safely attributed. Preserve them as legacy guest content and document that display-name matching is intentionally unsupported.
- **Guest write compatibility:** posts/comments now require a guest token to retain provable ownership; existing clients must request a token before writing.

## Rollout
Apply additive migrations through the normal deployment migration step, deploy the API, then guests can request an identity token before creating attributable content. Registration with that token converts linked content. Do not run production migrations, deploy, or mutate external services as part of this change. If a required migration or authorization check fails in verification, stop before deployment and correct the approved plan or implementation.

## Recovery
Before production deployment, preserve the additive migrations and code as a normal versioned release. If application verification fails, retain the data and roll back the code release only if it is compatible with the already-applied nullable columns; do not run destructive down migrations. A failed registration transaction must leave both the guest identity and its content unclaimed. Investigate token state before retrying a failed conversion.

## Tasks

### T01 — Add guest identities and user conversion

```yaml
executor: pinky
depends_on: []
context:
  required:
    - AGENTS.md
    - app/Models/User.php
    - app/Models/Post.php
    - app/Models/Comment.php
    - database/migrations/2026_12_26_000000_create_posts_table.php
    - routes/api.php
    - bootstrap/app.php
    - composer.json
    - app/Providers/AppServiceProvider.php
    - config/
    - tests/Feature/Api/PostApiTest.php
  optional: []
write_scope:
  - app/Models/
  - app/Http/Controllers/Api/
  - app/Http/Middleware/
  - app/Providers/AppServiceProvider.php
  - config/
  - database/migrations/
  - database/factories/
  - routes/api.php
  - bootstrap/app.php
  - composer.json
  - composer.lock
  - tests/Feature/Api/
verification:
  - id: V01
    kind: command
    argv: ["php", "artisan", "test", "tests/Feature/Api/GuestIdentityApiTest.php", "--compact"]
    cwd: "."
    timeout_seconds: 180
    required: true
```

**Objective**
Implement guest token issuance and use, registered-user bearer authentication, and secure conversion that claims all token-linked posts/comments.

**Constraints**
Use additive migrations; preserve existing rows and author display names; do not claim legacy rows by name; do not add unrelated account features; keep only one active Pinky writer.

**Acceptance criteria**
- AC01: A guest can obtain a high-entropy token and create posts/comments linked to the guest identity; an authenticated user can create both linked to that user.
- AC02: Registration requires a valid unused guest token and atomically transfers all linked content to the new user; login issues a user token only after valid credentials; invalid/reused tokens and duplicate emails fail without partial transfer.
- AC03: Token plaintext and credentials are absent from public responses and persisted guest token material is hashed.
- AC04: Feature tests cover token issuance, login, rate limiting, both write identities, conversion, failure atomicity, and legacy-row preservation.

### T02 — Add the global timeline and streak profile

```yaml
executor: pinky
depends_on: [T01]
context:
  required:
    - AGENTS.md
    - .pathframe/changes/social-feed-profiles/plan-001.md
    - app/Models/Post.php
    - app/Models/Comment.php
    - app/Models/User.php
    - app/Http/Resources/UserResource.php
    - routes/api.php
    - tests/Feature/Api/PostApiTest.php
  optional: []
write_scope:
  - app/Models/
  - app/Http/Controllers/Api/
  - app/Http/Resources/
  - routes/api.php
  - tests/Feature/Api/
verification:
  - id: V01
    kind: command
    argv: ["php", "artisan", "test", "tests/Feature/Api/FeedProfileApiTest.php", "--compact"]
    cwd: "."
    timeout_seconds: 180
    required: true
```

**Objective**
Expose the public global feed and public user profile with a current consecutive activity-day streak.

**Constraints**
Use the identity/ownership model delivered by T01; keep feed/profile responses free of tokens and credentials; apply application timezone for calendar-day boundaries.

**Acceptance criteria**
- AC01: `GET /api/feed` paginates posts from both guest and user identities newest-first, preserving usable author attribution.
- AC02: A public user profile exposes current streak days and last active date based on distinct days with at least one owned post or comment; same-day actions count once and a gap ends the current streak.
- AC03: Feature tests cover mixed-identity feed entries, pagination/order, empty activity, consecutive days, same-day duplicates, gaps, and conversion continuity.

### T03 — Integrated regression and semantic review

```yaml
executor: brain
depends_on: [T01, T02]
context:
  required:
    - AGENTS.md
    - .pathframe/changes/social-feed-profiles/plan-001.md
    - routes/api.php
    - tests/Feature/Api/
    - database/migrations/
  optional: []
write_scope: []
verification:
  - id: V01
    kind: command
    argv: ["php", "artisan", "test", "--compact"]
    cwd: "."
    timeout_seconds: 240
    required: true
  - id: V02
    kind: command
    argv: ["vendor/bin/pint", "--test"]
    cwd: "."
    timeout_seconds: 120
    required: true
```

**Objective**
Independently verify integrated identity, conversion, timeline, profile, and existing API behavior against the approved criteria.

**Constraints**
Review actual Pinky changes and migration behavior; do not expand scope or modify application code under this read-only task. If correction is needed, return it to Pinky under the approved task contracts.

**Acceptance criteria**
- AC01: Existing guest post/comment reads and writes, user listing, conversion, feed, and profile behavior pass the complete feature suite.
- AC02: All required automated checks pass and semantic review confirms additive data handling, ownership proof, and absence of token leakage.

## Acceptance
- AC01: Guests can create attributable posts/comments and convert to users while all token-linked content is retained under the new user.
- AC02: The global feed returns guest and user posts; profile streaks follow the chosen consecutive-calendar-day rule.
- AC03: Existing content remains intact, legacy rows are not claimable by display name, and public responses do not disclose credentials or tokens.
- AC04: Guest identity issuance, registration, and login apply configured rate limits.
- Final verification: T01 V01, T02 V01, and T03 V01/V02 pass; Brain reviews all changed files, migration compatibility, ownership conversion transaction, API response shapes, and each acceptance criterion.

## Assumptions
- “Connected guests and users” means all content is visible in one public global feed; no follow/connection graph exists or is added.
- Guests receive a token before making content they expect to claim later. Existing rows without a verifiable guest token remain unclaimable.
- User registration creates an account and issues an API bearer token; password reset and email verification are out of scope.
- Streak data means current consecutive days and last active date, using the configured application timezone; a missed calendar day ends the current streak.
- Add the official `laravel/sanctum` package for user bearer tokens; current package metadata supports Illuminate 13.
