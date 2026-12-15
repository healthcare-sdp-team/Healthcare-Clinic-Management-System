# M11.4D Administrator A-01 monitoring

Chrome loaded the Administrator route with one mocked appointment. The baseline run restored the M11.4C layout and monitoring CSS in the runtime copy before loading the page. Historical overflow of 180px at 390px and 177px at 768px did not reproduce in that fixture.

| Width | Baseline document | Baseline grid / parent | Final document | Final grid / parent |
|---:|---:|---:|---:|---:|
| 390 | 390 | 350 / 350 | 390 | 350 / 350 |
| 768 | 753 | 707 / 707 | 753 | 447 / 447 |
| 360 | 360 | 340 / 320 | 360 | 320 / 320 |

No first document-overflowing element was identified at 390px or 768px. At 360px the 340px track forced the monitoring grid and filter siblings 20px beyond their 320px parent. The fixed minima are now capped at 100% of available space, and filter actions wrap. The existing shared table scroll region still contains the same columns, server pagination, and filters. The 768px grid is narrower in the final layout because the desktop sidebar is visible there. This proves the fixture constraint correction and does not establish the cause of the prior hosted overflow with its original dataset.
