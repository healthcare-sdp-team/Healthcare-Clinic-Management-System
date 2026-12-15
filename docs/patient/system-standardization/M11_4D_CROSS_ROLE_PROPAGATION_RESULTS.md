# M11.4D cross-role propagation

The authenticated loopback mock opened four real dashboard routes. Primary button measurements came from the Patient Support Centre, Administrator monitoring, Doctor dashboard, and Receptionist Doctors route. Every dashboard used the same statistic-card markup, sidebar, theme and active navigation rule.

| Computed consumer | Approved baseline | Single temporary change | Restored |
|---|---|---|---|
| Primary button | `rgb(37, 99, 235)` | `rgb(124, 58, 237)` | Baseline |
| Active navigation background, primary test | `color(srgb 0.106275 0.254118 0.58098)` | `color(srgb 0.293922 0.165686 0.585294)` | Baseline |
| Sidebar background | `rgb(15, 23, 42)` | `rgb(21, 37, 68)` | Baseline |
| Active navigation background, sidebar test | `color(srgb 0.106275 0.254118 0.58098)` | `color(srgb 0.116863 0.278824 0.626863)` | Baseline |
| Shared statistic-card radius | `16px` | `27px` | Baseline |

Each run changed one declaration in the runtime theme copy only, reloaded with cache disabled, and verified the restored values. The desktop sidebar and the opened 360px drawer both inherited the changed sidebar token on all four roles. The final theme copy matched its approved bytes. No role stylesheet was edited during propagation.
