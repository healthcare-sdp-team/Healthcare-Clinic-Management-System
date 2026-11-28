(() => {
    /** Report view and interaction changes to the calling page as instance-scoped events. */
    function emit(root, name, detail, cancelable = false) {
        return root.dispatchEvent(new CustomEvent("calendar:" + name, { bubbles: true, detail, cancelable }));
    }

    /** Build a compact month pill using DOM text rather than event-supplied HTML. */
    function renderMonthEvent({ event, timeText, view }) {
        if (view.type !== "dayGridMonth") return true;

        const pill = document.createElement("span");
        pill.className = "ui-calendar__pill";
        const title = document.createElement("span");
        title.className = "ui-calendar__pill-title";
        title.textContent = event.title;
        pill.append(title);
        if (timeText) {
            const time = document.createElement("span");
            time.className = "ui-calendar__pill-time";
            time.textContent = timeText;
            pill.append(time);
        }
        return { domNodes: [pill] };
    }

    function colomboCalendarNow() {
        const parts = new Intl.DateTimeFormat("en-GB", {
            timeZone: "Asia/Colombo", year: "numeric", month: "2-digit", day: "2-digit",
            hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23",
        }).formatToParts(new Date());
        const fields = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
        // Standard FullCalendar uses UTC-backed markers for named zones without a plugin.
        // These wall-clock fields are for that calendar only.
        return `${fields.year}-${fields.month}-${fields.day}T${fields.hour}:${fields.minute}:${fields.second}`;
    }

    /** Initialize one Standard calendar and adapt its view to its available width. */
    function mount(root) {
        if (root.dataset.calendarReady) return;
        const body = root.querySelector("[data-calendar-body]");
        const message = root.querySelector("[data-calendar-message]");
        if (!window.FullCalendar?.Calendar) {
            message.textContent = "Calendar could not load. Check your connection and reload.";
            return;
        }

        try {
            const config = JSON.parse(root.querySelector("[data-calendar-options]").textContent);
            const viewButtons = config.viewSwitcher && config.views.length > 1 ? config.views.join(",") : "";
            const navigation = [config.navigation ? "prev,next" : "", config.todayButton ? "today" : ""]
                .filter(Boolean).join(" ");
            const isNarrow = () => root.clientWidth < 540;
            let narrow = isNarrow();
            const calendar = new FullCalendar.Calendar(body, {
                initialView: narrow ? config.mobileView : config.initialView,
                ...(config.initialDate ? { initialDate: config.initialDate } : {}),
                height: config.height,
                timeZone: config.timeZone,
                ...(config.timeZone === "Asia/Colombo" ? { now: colomboCalendarNow } : {}),
                firstDay: config.firstDay,
                businessHours: config.businessHours,
                headerToolbar: { left: navigation, center: "title", right: viewButtons },
                buttonText: { today: "Today", month: "Month", week: "Week", day: "Day", list: "List" },
                views: {
                    dayGridMonth: {
                        dayHeaderFormat: { weekday: "long" },
                        eventTimeFormat: { hour: "numeric", minute: "2-digit", meridiem: "short" },
                    },
                },
                dayMaxEvents: true,
                eventDisplay: "block",
                events: config.events,
                selectable: config.selectable,
                eventInteractive: config.eventClickable,
                eventStartEditable: config.draggable,
                eventDurationEditable: config.resizable,
                eventClassNames: ({ event }) => [
                    "ui-badge--color-" + event.extendedProps.statusColor,
                    ...(event.backgroundColor ? ["ui-calendar__event--custom"] : []),
                ],
                eventContent: renderMonthEvent,
                eventDidMount: ({ event, el, timeText }) => {
                    const status = event.extendedProps.status;
                    const statusLabel = status ? " — " + status : "";
                    const label = event.title + statusLabel + (timeText ? " — " + timeText : "");
                    el.title = label;
                    if (config.eventClickable) el.setAttribute("aria-label", label);
                },
                ...(config.eventClickable ? { eventClick: (info) => emit(root, "event-click", info) } : {}),
                select: (info) => emit(root, "select", info),
                datesSet: (info) => emit(root, "dates-change", info),
                // Mutations remain in this instance. A caller can prevent them or call info.revert().
                eventDrop: (info) => {
                    if (!emit(root, "event-drop", info, true)) info.revert();
                },
                eventResize: (info) => {
                    if (!emit(root, "event-resize", info, true)) info.revert();
                },
            });

            calendar.render();
            root.dataset.calendarReady = "true";
            message.hidden = true;

            if ("ResizeObserver" in window) {
                let previousWidth = root.clientWidth;
                let frame;
                new ResizeObserver(() => {
                    const width = root.clientWidth;
                    if (!width || width === previousWidth) return;
                    previousWidth = width;
                    cancelAnimationFrame(frame);
                    frame = requestAnimationFrame(() => {
                        const nextNarrow = isNarrow();
                        if (nextNarrow !== narrow) {
                            narrow = nextNarrow;
                            const view = narrow ? config.mobileView : config.initialView;
                            if (calendar.view.type !== view) calendar.changeView(view);
                        }
                        calendar.updateSize();
                    });
                }).observe(root);
            }
        } catch {
            message.textContent = "Calendar could not be displayed.";
        }
    }

    document.querySelectorAll("[data-ui-calendar]").forEach(mount);
})();
