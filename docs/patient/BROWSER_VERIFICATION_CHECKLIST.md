# Patient Module - Browser Verification Checklist (F02)

## Overview
Verification of all 16 Patient pages at 4 viewport sizes in Chrome to confirm layout restoration after CSS rewrite (commit 4a2ae2a).

## Viewport Sizes to Test
| Size | Width | Device Category |
|------|-------|-----------------|
| Desktop Large | 1440px | Desktop |
| Desktop Medium | 1200px | Desktop (breakpoint) |
| Tablet | 768px | Tablet (breakpoint) |
| Mobile | 390px | Mobile (breakpoint) |

## 16 Patient Pages to Verify

### Core Dashboard Pages
1. **Dashboard** - `/patient/index.php`
   - [ ] Sidebar navigation visible and functional
   - [ ] Quick action cards (4 cards in grid)
   - [ ] Upcoming appointments section
   - [ ] Recent notifications section
   - [ ] Responsive: sidebar collapses to drawer on mobile

2. **Healthcare Services** - `/patient/services.php`
   - [ ] Service list with filters
   - [ ] Card layout responsive
   - [ ] Navigation to doctors page

3. **Find Doctors** - `/patient/doctors.php`
   - [ ] Doctor cards with filters
   - [ ] Specialty/clinic/service filters
   - [ ] Book appointment links

4. **Doctor Profile** - `/patient/doctor-profile.php`
   - [ ] Doctor details display
   - [ ] Availability calendar
   - [ ] Book appointment CTA

### Appointment Management
5. **Book Appointment** - `/patient/book-appointment.php`
   - [ ] Step-by-step booking flow
   - [ ] Clinic/service/date/time selection
   - [ ] Confirmation step

6. **My Appointments** - `/patient/appointments.php`
   - [ ] Appointment list with filters
   - [ ] Status badges
   - [ ] Pagination
   - [ ] Responsive table/card view

7. **Appointment Details** - `/patient/appointment-details.php`
   - [ ] Full appointment details
   - [ ] Reschedule/cancel actions
   - [ ] Doctor/clinic info

8. **Reschedule Appointment** - `/patient/reschedule-appointment.php`
   - [ ] Available slots display
   - [ ] Confirmation flow

### Consultations
9. **Consultations** - `/patient/consultations.php`
   - [ ] Consultation history list
   - [ ] Filters and search
   - [ ] Status display

10. **Consultation Details** - `/patient/consultation-details.php`
    - [ ] Clinical notes display
    - [ ] Prescriptions section
    - [ ] Follow-up info

### Notifications
11. **Notifications** - `/patient/notifications.php`
    - [ ] Notification list with tabs (All/Unread/Read)
    - [ ] Mark as read functionality
    - [ ] Links to related pages

### Profile
12. **My Profile** - `/patient/profile.php`
    - [ ] Profile information display
    - [ ] Edit profile form (if enabled)
    - [ ] Appointment preferences
    - [ ] Medical history section

### Support Centre (NEW - M23)
13. **Support Centre** - `/patient/support.php`
    - [ ] Action buttons (Submit, My Requests)
    - [ ] FAQ accordion sections (6 categories)
    - [ ] Search and filter functionality
    - [ ] Responsive layout

14. **Submit Support Request** - `/patient/submit-support-request.php`
    - [ ] Form with all fields (type, subject, description, clinic, appointment)
    - [ ] Validation and error display
    - [ ] Dropdowns for clinics and appointments
    - [ ] Success redirect to My Requests

15. **My Support Requests** - `/patient/my-support-requests.php`
    - [ ] Table with columns: Reference, Type, Subject, Submitted, Status, Actions
    - [ ] Search, type filter, status filter
    - [ ] Pagination
    - [ ] Empty state with CTA
    - [ ] View details links

16. **Support Request Details** - `/patient/support-request-details.php`
    - [ ] Request details (type, subject, description, clinic, appointment)
    - [ ] Status badge
    - [ ] Clinic response section (or pending state)
    - [ ] Sidebar with quick summary and next steps
    - [ ] Back navigation

## Authentication Pages (8 pages)
17. **Login** - `/auth/login.php`
18. **Register** - `/auth/register.php`
19. **Forgot Password** - `/auth/forgot-password.php`
20. **Reset Password** - `/auth/reset-password.php`
21. **Callback** - `/auth/callback.php`
22. **Complete Registration** - `/auth/complete-registration.php`
23. **Logout** - `/auth/logout.php`
24. **Password Required** - `/auth/password-required.php`

## Verification Criteria per Page

### Layout Integrity
- [ ] Sidebar fixed at 260px on desktop, collapses to drawer on mobile (< 768px)
- [ ] Topbar sticky at top, 64px height
- [ ] Main content area with proper margins (260px left on desktop)
- [ ] No horizontal scroll at any viewport
- [ ] Footer positioned correctly

### Typography & Spacing
- [ ] Headings use correct scale (h1: 1.875rem, h2: 1.5rem, h3: 1.25rem)
- [ ] Body text 1rem, line-height 1.6
- [ ] Consistent spacing using CSS variables (--pat-space-*)
- [ ] No text overflow or clipping

### Color & Theme
- [ ] CSS variables (--pat-*) used consistently
- [ ] Light theme renders correctly
- [ ] Dark theme (if implemented) renders correctly
- [ ] Status badges use correct colors (green/blue/yellow/red)
- [ ] Focus states visible (2px outline, --pat-focus-ring)

### Interactive Elements
- [ ] Buttons: primary, outline, ghost variants work
- [ ] Form inputs: focus states, validation states
- [ ] Navigation links: active states, hover states
- [ ] Dropdowns: open/close, keyboard navigation
- [ ] Modals/drawers: open/close, backdrop, focus trap

### Responsive Behavior
- [ ] 1440px: Full sidebar, 4-column grids, table views
- [ ] 1200px: Full sidebar, 3-column grids where applicable
- [ ] 768px: Sidebar drawer, 2-column grids, card views
- [ ] 390px: Sidebar drawer, 1-column stacks, full-width buttons

### Accessibility
- [ ] Skip to content link works
- [ ] ARIA labels on interactive elements
- [ ] Focus order logical
- [ ] Color contrast meets WCAG AA
- [ ] Screen reader announcements for dynamic content

## Known Issues to Monitor
- [ ] PJAX navigation doesn't break layout on page transitions
- [ ] Sidebar active state updates correctly on navigation
- [ ] Notification badge updates in topbar
- [ ] Lucide icons render correctly
- [ ] Form submissions don't cause layout shift

## Test Environment
- **Server**: PHP built-in on port 19091 (`php -S localhost:19091 -t public`)
- **Browser**: Chrome (latest)
- **DevTools**: Device toolbar for viewport testing
- **Auth**: Test patient account required for portal pages

## Verification Status
| Page | 1440px | 1200px | 768px | 390px | Notes |
|------|--------|--------|-------|-------|-------|
| Dashboard | ☐ | ☐ | ☐ | ☐ | |
| Services | ☐ | ☐ | ☐ | ☐ | |
| Doctors | ☐ | ☐ | ☐ | ☐ | |
| Doctor Profile | ☐ | ☐ | ☐ | ☐ | |
| Book Appointment | ☐ | ☐ | ☐ | ☐ | |
| My Appointments | ☐ | ☐ | ☐ | ☐ | |
| Appointment Details | ☐ | ☐ | ☐ | ☐ | |
| Reschedule | ☐ | ☐ | ☐ | ☐ | |
| Consultations | ☐ | ☐ | ☐ | ☐ | |
| Consultation Details | ☐ | ☐ | ☐ | ☐ | |
| Notifications | ☐ | ☐ | ☐ | ☐ | |
| Profile | ☐ | ☐ | ☐ | ☐ | |
| Support Centre | ☐ | ☐ | ☐ | ☐ | NEW |
| Submit Request | ☐ | ☐ | ☐ | ☐ | NEW |
| My Requests | ☐ | ☐ | ☐ | ☐ | NEW |
| Request Details | ☐ | ☐ | ☐ | ☐ | NEW |

## Sign-off
- **Verified by**: 
- **Date**: 
- **Chrome Version**: 
- **Overall Status**: PASS / FAIL