# M11.4B reusable component catalogue

| Group | Reuse now | Adopt through an existing renderer or a bounded extension |
|---|---|---|
| Application structure | Dashboard layout, sidebar, topbar and mobile navigation; Auth split layout | Shared document shell composition, container, page header, breadcrumbs and content section. Keep the Auth display variant on the same asset/token foundation. |
| Dashboard and detail | Stat card, content card, charts | Information/summary/detail panels, section headings and activity lists using card and semantic lists or `dl`; first consumers are Patient appointments and cross-role support details. |
| Actions | Button renderer with primary, secondary, outline, danger, and icon slots | Link and icon-only variants use the same styling contract. Per-action disabled/loading state is explicit. |
| Fields | Existing CSS and native controls in Auth and role views | Shared field markup for text, email, password, number, date, select, textarea, checkbox, radio and search. Labels, help, validation and action group are composed around native controls. |
| Tables | Responsive table, header, actions, pagination, built-in loading/empty state | Preserve the existing table scroll region and cell types; extract a common search/filter bar only where comparable server query patterns already exist. |
| Semantics | Badge, topbar avatar and date helpers | Reuse badge semantically for appointment/support status. Use locale-formatted display and machine-readable `time` without changing timestamps. Reuse avatar display, including initials fallback and authorization. |
| Feedback | Native dialogs in Patient, feedback script used by Patient/Admin, layout dropdown | Shared confirmation, toast, alert, loading, empty/error, notification item/count; native disclosure where sufficient. Skeleton allowed only for a currently deferred data surface. Retain existing tooltip behavior only where supported. |
| Scheduling | Calendar, bar/line/pie charts and asset loaders | Preserve chart alternatives and calendar fallback list. Read-only default. Keep role callbacks separate. |

The [contracts](M11_4B_SHARED_COMPONENT_CONTRACTS.md) and [consumer matrix](M11_4B_COMPONENT_CONSUMER_MATRIX.md) define parameter, owner and migration details.
