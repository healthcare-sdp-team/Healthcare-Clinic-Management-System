# M11.4C responsive and accessibility report

Authenticated Patient dashboard in headless Chrome, with the local mock runtime:

| Requested width (px) | Document scroll width (px) | Horizontal overflow (px) |
|---:|---:|---:|
| 1920 | 1905 | 0 |
| 1440 | 1425 | 0 |
| 1024 | 1009 | 0 |
| 768 | 753 | 0 |
| 390 | 390 | 0 |
| 360 | 360 | 0 |

The existing browser regression also verified discard-dialog initial focus, Shift+Tab and Escape, clean and restored form navigation, successful mock support submission, visible profile controls at five widths, and mock sign-in/edit/save. It measured the support dialog at 1440, 768 and 390px. This run did not complete contrast, reduced-motion, every control-size, mobile drawer, or populated cross-role table checks.

The Administrator overflowing element and exact grid or filter widths remain open. Historical evidence and source candidates are recorded in the [owner review package](M11_4C_OWNER_REVIEW_PACKAGE.md). No Administrator correction or resolution is claimed.
