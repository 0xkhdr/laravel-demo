---
schema: pathframe.plan/v2
change_id: guest-blog-api
revision: 2
mode: standard
---

# Guest blog posts and comments API

## Intent
Add a small public blog API where visitors can read posts, publish a post, and comment on a post without signing in, while restoring the already documented and tested public user listing endpoint.

## Requirements
- Visitors can list and view posts, create posts, and add comments to existing posts without authentication.
- Posts store a guest author name, title, and body. Comments store a guest author name and body and belong to one post.
- Create requests validate required text and return JSON with appropriate success and validation responses.
- The existing public user list contract in `tests/Feature/Api/UserListTest.php` works unchanged.

## Design
Follow existing Laravel API and Eloquent conventions. Add `Post` and `Comment` models, factories, and additive migrations. Expose `GET /api/posts` (paginated), `GET /api/posts/{post}` (including comments), `POST /api/posts`, and `POST /api/posts/{post}/comments`. Restore `GET /api/users` with its tested pagination, ordering, and resource field contract. Use request validation and JSON responses; no authentication, UI, moderation workflow, or extra dependencies.

## Scope
- In scope: post/comment persistence, model relationships, public JSON endpoints, factories, feature coverage, and restoration of the missing user listing controller needed by the existing regression suite.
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
    - app/Models/Post.php
    - app/Models/Comment.php
    - app/Http/Controllers/Api/PostController.php
    - tests/Feature/Api/PostApiTest.php
  optional: []
write_scope:
  - app/Models/Post.php
  - app/Models/Comment.php
  - app/Http/Controllers/Api/PostController.php
  - database/migrations/
  - database/factories/PostFactory.php
  - database/factories/CommentFactory.php
  - routes/api.php
  - tests/Feature/Api/PostApiTest.php
verification:
  - id: V01
    kind: command
    argv: ["php", "artisan", "test", "tests/Feature/Api/PostApiTest.php", "--compact"]
    cwd: "."
    timeout_seconds: 120
    required: true
```

**Objective**
Implement persistent guest-readable and guest-writable post/comment endpoints.

**Constraints**
Use additive migrations; do not add dependencies or authentication.

**Acceptance criteria**
- AC01: Public post list and detail endpoints return persisted posts, with detail exposing comments.
- AC02: Guests can create posts/comments linked to a post; invalid input and unknown post IDs receive appropriate client errors.
- AC03: Feature tests cover read, create, validation, and relationship behavior.

### T02 — Restore the existing user listing endpoint

```yaml
executor: brain
depends_on: [T01]
context:
  required:
    - routes/api.php
    - app/Models/User.php
    - app/Http/Resources/
    - tests/Feature/Api/UserListTest.php
  optional: []
write_scope:
  - app/Http/Controllers/Api/UserController.php
  - app/Http/Resources/UserResource.php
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
Implement the missing public user listing controller/resource to satisfy its existing tested contract without changing its route or tests.

**Constraints**
Do not change existing user tests or user model behavior; expose only the tested public fields.

**Acceptance criteria**
- AC01: Existing user listing tests pass, including pagination, newest-first order, and sensitive-field masking.

## Acceptance
- AC01: All public blog endpoints work with SQLite in-memory and comments belong to the requested post.
- AC02: The unchanged public user listing contract passes.
- Final verification: T01 V01, T02 V01, and T02 V02 pass; inspect final diff against AC01–AC03 and both user regression criteria.

## Assumptions
- “App” means API functionality because this repository is explicitly a REST API demo.
- Guest author names are submitted with each post/comment; no account or ownership model is introduced.
- Posts and comments use `title`, `body`, and `author_name`; list pagination follows Laravel's standard paginator.
