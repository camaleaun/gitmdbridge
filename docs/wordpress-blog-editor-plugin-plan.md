# WordPress Plugin Proposal for Git-Backed Markdown Content

## Working Title

WordPress plugin to view, manage, and publish Markdown content to Git repositories, as blog and documentation.

## Name

Git Markdown Bridge

## Slug

gitmdbridge

Reasoning:
- Clear meaning: it connects Markdown workflow between WordPress and Git repositories.
- Short and memorable.
- Flexible for future modules (translations, media processing, scheduling).

## Vision

Create a WordPress plugin that allows editors to draft, review, and publish Markdown content from the WordPress admin while keeping Git repositories as source-of-truth for deployed static content.

Support is focused on Markdown content used as blog and documentation.

## Problem Statement

Current workflow has friction for non-technical editing:
- Content and metadata require direct file changes.
- Publishing depends on git operations and deployment understanding.
- Consistency checks (path conventions, translations, and media rules) are manual.

## Product Goals

1. Enable editors to manage posts in WordPress without git knowledge.
2. Preserve repository-first governance and deployment automation.
3. Enforce content standards automatically.
4. Reduce publishing errors and time-to-publish.

## Core Use Cases

1. Create new Markdown content entries with required metadata.
2. Create or link pt-BR translation with origin mapping.
3. Update existing content and trigger publication.
4. Validate content before publishing.
5. Track publish status and deployment result.

## MVP Scope

### Editorial Features

1. Content form with required fields:
- title
- description
- pubDate
- slug
- language
- sourceId or origin mapping
2. Rich text body editor with Markdown-compatible output.
3. Thumbnail upload and validation (jpg, png).

### Workflow Features

1. Save draft in WordPress.
2. Validate and export post to repository-compatible structure.
3. Open a pull request automatically or push to configurable branch.
4. Trigger deployment workflow.

### Validation Rules

1. Slug uniqueness per language.
2. Required metadata completeness.
3. Translation origin reference required for pt-BR.
4. Thumbnail fallback behavior consistency.

## Non-MVP (Phase 2+)

1. AI-assisted summary and translation suggestions.
2. Editorial approval roles and multi-step review.
3. Bulk import and migration tools.
4. Content analytics and editorial performance dashboard.

## Technical Architecture (Initial)

### WordPress Side

1. Admin UI page for post management.
2. Custom post type or plugin-managed tables.
3. Settings page for repository and token configuration.

### Integration Side

1. GitHub API client module.
2. Branch and commit service.
3. Pull request creation service.
4. Deployment trigger and status polling service.

### Security

1. Store secrets in WordPress options with encryption strategy.
2. Role-based capabilities for publish actions.
3. Audit log for all publish operations.

## Data Mapping to Repository

1. EN content:
- <content-root>/<slug>/post.md
- <content-root>/<slug>/thumbnail.jpg or png
2. pt-BR content:
- <i18n-root>/pt-BR/<slug>/post.md
- <i18n-root>/pt-BR/<slug>/thumbnail.jpg or png
- origin field linked to EN slug

## Suggested Milestones

1. Milestone 1: Discovery and technical spike (1 week)
2. Milestone 2: MVP editor and validation engine (2 weeks)
3. Milestone 3: GitHub integration and PR flow (2 weeks)
4. Milestone 4: Publish orchestration and QA hardening (1-2 weeks)

## Risks and Mitigations

1. Risk: schema drift between plugin output and Astro expectations
- Mitigation: shared schema contract and automated fixture tests
2. Risk: failed deploy after successful content export
- Mitigation: deploy status callback and rollback guidance
3. Risk: credential misuse
- Mitigation: minimal token scopes and role-restricted actions

## Success Metrics

1. Time to publish reduced by at least 50 percent.
2. Publish failure rate below 5 percent.
3. Manual git interventions per month reduced significantly.
4. Editorial adoption by non-technical users.

## Start Plan (Next 7 Days)

1. Confirm plugin name and MVP boundary.
2. Define metadata schema contract aligned with current Astro collections.
3. Build low-fidelity admin UI screens.
4. Implement a GitHub API proof-of-concept for commit plus pull request.
5. Validate one full EN and one pt-BR publish cycle in staging.
