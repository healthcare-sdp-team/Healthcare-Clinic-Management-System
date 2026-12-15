# M11.4C reusable component implementation

The existing shell, card, statistic-card, button, badge and table sources remain the component inventory for this slice. The table radius adopts the canonical token while retaining its computed baseline value. Existing renderer variants and defaults are documented in [M11.4B component contracts](M11_4B_SHARED_COMPONENT_CONTRACTS.md).

The fixture renders two statistic cards per role with escaped labels, a validated local link and a rejected unsafe link. Layout, card, button, badge and table entry-point imports emitted zero bytes. The statistic-card import emitted exactly two leading bytes (`0d0a`). The A-02 correction requires Shared UI and Administrator approval. The PDF export fixture was not run.
