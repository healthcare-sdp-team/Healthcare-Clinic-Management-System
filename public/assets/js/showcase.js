(() => {
    // The dashboard script owns the shared sidebar and drawer interactions.
    const library = document.querySelector(".showcase-dashboard");
    if (!library) return;

    /** Copy only the displayed snippet and announce the actual browser result. */
    async function copySnippet(button) {
        const preview = button.closest("[data-showcase-snippet]");
        const code = preview.querySelector("pre code");
        const status = preview.querySelector("[role='status']");
        try {
            await navigator.clipboard.writeText(code.textContent);
            status.textContent = "Code copied.";
        } catch {
            status.textContent = "Clipboard unavailable. Select and copy the code manually.";
        }
    }

    library.addEventListener("click", (event) => {
        const button = event.target.closest("[data-showcase-copy]");
        if (button) copySnippet(button);
    });

    const specimens = library.querySelectorAll("[data-type-specimen]");
    if (specimens.length) {
        const measure = () => specimens.forEach(specimen => {
            const target = specimen.querySelector(specimen.dataset.typeSpecimen);
            const { fontSize, fontWeight, lineHeight } = getComputedStyle(target);
            specimen.querySelector("[data-type-metrics]").textContent =
                `${fontSize} size · ${fontWeight} weight · ${lineHeight} line height`;
        });
        measure();
        window.addEventListener("resize", measure);
    }
})();
