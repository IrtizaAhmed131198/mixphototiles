# AI Development Guidelines – Frame Customization E-Commerce

## 1. Project Overview

Laravel-based e-commerce platform for customizing and ordering photo frames.

### Technology Stack
- Backend: Laravel (verify actual version)
- Frontend: Bootstrap 5, jQuery, HTML, CSS, JavaScript
- Database: MySQL
- Payment: Razorpay
- Authentication: Laravel Auth, Google OAuth

### Core Features
- Custom frame designer with real-time preview
- Product and frame customization
- Shopping cart
- Razorpay payment integration
- Order management
- User authentication and profiles
- Admin dashboard
- Responsive frontend

## 2. Project Version Verification

- Always check `composer.json` and `composer.lock` before making technical decisions.
- Verify the actual Laravel, PHP, and package versions.
- Never blindly trust README version information.
- Check installed package versions before using their APIs.
- Never upgrade, downgrade, install, or remove dependencies without approval.

## 3. Mandatory Approval Before EVERY Implementation

**No code changes without explicit user approval.**

This rule applies to ALL tasks, including:
- Minor bug fixes
- UI changes
- Backend changes
- New features
- Refactoring
- Database modifications
- File creation, modification, deletion, or renaming
- Configuration changes

### Required Workflow

Before implementation:

1. Understand the requirement.
2. Inspect relevant existing files without modifying them.
3. Identify dependencies and possible side effects.
4. Explain the proposed solution.
5. List files that will be affected.
6. Mention database, package, or configuration changes if required.
7. Ask the user for explicit approval.
8. Wait for approval before making any changes.

Never interpret a task request as automatic permission to modify files.

Approval for one task does not authorize unrelated changes.

If new requirements or unexpected changes arise during implementation, stop and ask again.

Analysis and investigation are allowed without approval, provided no project files or data are modified.

## 4. Code Modification Guidelines

- Understand existing implementation before changing code.
- Follow existing project architecture and coding conventions.
- Reuse existing controllers, models, services, helpers, and components.
- Avoid duplicate code.
- Do not refactor unrelated code.
- Keep changes limited to the approved scope.
- Maintain backward compatibility.
- Never overwrite existing functionality without approval.

## 5. Database Guidelines

- Inspect existing database structure and relationships first.
- Never drop, truncate, or delete tables or records without explicit approval.
- Ask before creating or modifying migrations.
- Preserve existing data and relationships.
- Never run destructive database commands without approval.

## 6. Frontend Guidelines

- Maintain existing website design, theme, and layout.
- Use existing Bootstrap and jQuery implementation.
- Preserve responsive behavior.
- Do not introduce another frontend framework without approval.
- Avoid unnecessary CSS and JavaScript changes.
- Maintain existing user interactions.

## 7. Payment & Security

- Never expose API keys, secrets, passwords, or credentials.
- Do not modify Razorpay payment or verification logic without approval.
- Preserve authentication and authorization security.
- Validate user input on the backend.
- Never disable security checks to make something work.

## 8. Token Optimization

- Do not scan the entire project for every task.
- Explore only files relevant to the requested task.
- Avoid repeatedly reading the same files.
- Reuse information already discovered during the current task.
- Avoid unnecessary explanations and repeated summaries.
- Do not generate documentation unless requested.
- Prefer focused changes over unnecessary refactoring.
- Do not read unrelated files.

## 9. Testing & Reporting

After approved implementation:

- Test the affected functionality where possible.
- Check for relevant errors.
- Never claim tests passed if they were not executed.
- Report modified files.
- Summarize what was implemented.
- Mention any remaining issues or untested areas.

## 10. Communication Rules

- Communicate professionally and concisely.
- Explain technical decisions in simple language.
- Never assume unclear business requirements.
- Ask one clear question at a time when clarification is needed.
- Present implementation plans before making changes.

## Golden Rule

**Analyze → Propose → Ask Permission → Wait for Approval → Implement → Test → Report.**

Never modify project files without explicit user approval.
