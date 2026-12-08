# M11.4D responsive and accessibility results

The first full browser run detected zero dashboard document overflow at all 24 role/viewport combinations. The populated loopback mock used real PHP route entry points.

| Width | Patient | Doctor | Administrator | Receptionist |
|---:|---:|---:|---:|---:|
| 1920 | 1905 | 1905 | 1905 | 1920 |
| 1440 | 1425 | 1425 | 1425 | 1440 |
| 1024 | 1009 | 1009 | 1009 | 1024 |
| 768 | 753 | 753 | 753 | 753 |
| 390 | 390 | 390 | 390 | 390 |
| 360 | 360 | 360 | 360 | 360 |

Values are document scroll widths in pixels. In the four authenticated dashboards Chrome measured identical sidebar contrast ratios of 17.06:1 for navigation text, 9.42:1 for active text, 6.34:1 for the active icon, and 13.98:1 for the measured drawer focus indicator. The exercised links and drawer close control measured at least 44px in height. All four drawers passed Escape and focus return, and all four removed the drawer transition under reduced motion. The separate Patient regression also passed discard-dialog focus and keyboard traversal, support submission, five profile viewport checks, and sign-in/edit/save.

The detailed Administrator baseline and constraint measurements are in the [A-01 report](M11_4D_ADMINISTRATOR_A01_RESPONSIVE_REPORT.md). Six-width coverage of every nested form, notification and detail screen, and interactive chart/calendar behavior with real CDN assets, remain expanded regression tasks.
