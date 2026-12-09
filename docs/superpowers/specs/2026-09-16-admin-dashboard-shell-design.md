# IT Support Workflow Admin Dashboard Shell Design

## Goal

Restyle authenticated IT Support Workflow System pages as one consistent, responsive helpdesk administration interface without changing database records, URLs, role permissions, or workflow behavior.

## Scope

The public home, login, and registration pages keep their existing public layout. Every authenticated page receives a dashboard shell with a persistent desktop sidebar, white top bar, and a main workspace. The role determines visible navigation items; access control remains enforced in the existing PHP page guards.

## Visual System

- Sidebar: dark navy `#102f4d`, approximately 250px wide on desktop, compact menu trigger below 980px.
- Workspace: light blue-gray background with white content cards, 12px to 16px radii, and restrained shadows.
- Accent cards: blue, green, purple, and orange only for quick actions and operational emphasis.
- Header: system-status indicator, refresh action, menu control, signed-in user, and log out link.
- Typography and badges retain the existing accessible, simple course-project style.

## Navigation

The common shell renders these destinations when the user role permits them:

| Destination | Requester | Technician | Administrator |
| --- | --- | --- | --- |
| Dashboard | Yes | Yes | Yes |
| Ticket Queue | Own tickets | Assigned tickets | All tickets |
| Create Ticket | Yes | No | No |
| Assets | Read-only assigned assets | Assigned assets | Asset inventory |
| Reports | No | No | Yes |
| User Management | No | No | Existing administrator entry point if available |
| System Settings | No | No | Existing administrator entry point if available |

Unavailable administrator-only destinations must be presented as non-navigating labels when a matching route does not exist, rather than adding new unimplemented pages.

## Page Presentation

### Administrator Dashboard

Keep the current live ticket calculations and present them through the requested title/subtitle, four route-backed quick-action cards, existing KPI values, Pending Center, Technician Workload, Tickets by Status, SLA Review Queue, Unassigned Tickets, Escalation Reasons, Recent Activity, filtering, and Ticket Queue sections. Requested sample wording is used only where it matches live data; counts and ticket IDs remain database-driven.

### Reports and Ticket Queue

Reports keep their SQL queries and present KPI cards, executive summary, SLA health, escalation review, resolution trend, and report cards/tables. The Ticket Queue keeps its existing 13 database-backed columns, while gaining readable spacing, colored badges, and local table overflow below the desktop threshold.

### Other Authenticated Pages

Requester, Technician, ticket-detail, asset, assignment, and form pages inherit the shared dashboard shell and retain their page-specific cards/forms. No workflow fields, comment permissions, or history rendering changes.

## Responsiveness and Verification

At desktop widths around 1440px, sidebar, top bar, cards, and dashboard grids fit without a page-level horizontal scrollbar. At 980px and below, the sidebar collapses behind a menu button; tables retain a local horizontal scrolling container if necessary. A PHP static layout test plus PHP syntax checks and Playwright screenshots verify the change.
