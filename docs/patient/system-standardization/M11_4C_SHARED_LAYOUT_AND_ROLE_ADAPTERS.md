# M11.4C shared layout and role adapters

`renderDashboardDocument(string $role, string $title, string $body, array $assetKeys = []): string` renders one English HTML document with UTF-8, viewport, escaped title, registered assets and trusted rendered body. It reuses the existing dashboard fragment, sidebar, topbar and responsive layout. Existing fragment callers retain their original entry point.

The Patient dashboard passes the body rendered by `renderPatientLayout()`. The Patient adapter still supplies navigation, identity, unread count, actions and feedback. Existing Doctor, Administrator and Receptionist authorization and adapters were left in place. Rendering fixtures select each role through existing navigation configuration, including the empty Receptionist default. Actual Receptionist navigation must be supplied by the owner integration. Role and asset configuration grant no access and accept no request-selected identifiers.
