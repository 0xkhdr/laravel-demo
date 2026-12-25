---
schema: pathframe.plan/v2
change_id: guest-blog-api
revision: 1
mode: standard
---

# Guest blog posts and comments API

## Intent
Add a small public blog API where visitors can read posts, publish a post, and comment on a post without signing in.

## Requirements
- Visitors can list and view posts, create posts, and add comments to existing posts without authentication.
- Posts store a guest author name, title, and body. Comments store a guest author name and body and belong to one post.
- Create requests validate required text and return JSON with appropriate success and validation responses.
- Existing user listing behavior remains outside this change.

## Design
Follow the existing Laravel API route and Eloquent conventions. Add `Post` and `Comment` models, factories, and additive migrations. Expose `GET /api/posts` (paginated), `GET /api/posts/{post}` (including comments), `POST /api/posts`, and `POST /api/posts/{post}/comments`. Use request validation and JSON responses; no authentication, UI, moderation workflow, or extra dependencies.

## Scope
- In scope: post/comment persistence, model relationships, public JSON endpoints, factories, and feature coverage.
- Out of scope: frontend pages, user accounts, editing/deleting posts or comments, moderation, rate limiting, and deployment changes.

## Tasks

### T01 — Deliver guest blog API

```yaml
executor: brain
depends_on: []
context:
  required:
    - AGENTS.md
    - routes/api.php
    - tests/Pest.php
    - tests/Feature/Api/UserListTest.php
    - database/migrations/
  optional: []
write_scope:
  - app/Models/
  - app/Http/Controllers/Api/
  - app/Http/Resources/
  - database/migrations/
  - database/factories/
  - routes/api.php
  - tests/Feature/Api/
verification:
  - id: V01
    kind: command
    argv: ["php", "artisan", "test"]
    cwd: "."
    timeout_seconds: 180
    required: true
  - id: V02
    kind: command
    argv: ["vendor/bin/pint", "--test"]
    cwd: "."
    timeout_seconds: 120
    required: true
```

**Objective**
Implement the guest-readable and guest-writable post/comment API with persistent data and automated feature coverage.

**Constraints**
Use additive migrations; keep the existing public users endpoint behavior unchanged; do not add dependencies or authentication.

**Acceptance criteria**
- AC01: Public post list and detail endpoints return persisted posts, with detail exposing its comments.
- AC02: Unauthenticated visitors can create posts and comments linked to the requested post; invalid input and unknown post IDs receive appropriate client error responses.
- AC03: Feature tests cover read, create, validation, and relationship behavior.

## Acceptance
- AC01: All four public endpoint behaviors work with SQLite in-memory and preserve the existing users endpoint.
- Final verification: V01 and V02 pass; review the diff and migration/model/route behavior against AC01–AC03.

## Assumptions
- “App” means API functionality because this repository is explicitly a REST API demo.
- Guest author names are submitted with each post/comment; no account or ownership model is introduced.
- Posts and comments use `title`, `body`, and `author_name`; list pagination follows Laravel's standard paginator.
