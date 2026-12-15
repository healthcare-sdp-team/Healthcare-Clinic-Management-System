# M11.4D centralized Navy theme

The authoritative source is `public/assets/css/theme.css`.

| Semantic role | Value |
|---|---|
| Sidebar and drawer | `#0F172A` |
| Sidebar heading/brand and link foreground | `#F8FAFC` |
| Sidebar muted and icon | `#CBD5E1` |
| Sidebar border | `#475569` |
| Sidebar hover surface and foreground | `#1E293B`, `#FFFFFF` |
| Sidebar active surface and foreground | 55% primary mixed with sidebar base in sRGB, `#FFFFFF` |
| Sidebar focus and active rail | `#BFDBFE` |
| Primary and hover | `#2563EB`, `#1D4ED8` |
| Main background, surface, border | `#F8FAFC`, `#FFFFFF`, `#E2E8F0` |
| Main text and muted text | `#0F172A`, `#64748B` |
| Success, warning, error | `#16A34A`, `#D97706`, `#DC2626` |
| Font and shared radii | Inter, `6px / 10px / 16px` |

The common layout uses the sidebar semantics in desktop, dark-mode shell, and mobile drawer. The active background uses a darker mix to maintain white text contrast while following the primary token. Sidebar links and drawer close target use 44px minimum size. CSS and the drawer controller share the 760px breakpoint. Patient-specific sidebar colors and breakpoint compensation were removed. Status components retain their existing semantic foreground/tint conventions.
