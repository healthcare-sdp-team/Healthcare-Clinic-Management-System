# Package F production catalog decisions

The identifiers below are proposals for owner review. No proposed catalog entries or Patient/Doctor assignments were written to hosted.

| Proposed code and label | Potential offering relationship | Owner decision |
|---|---|---|
| `initial` — Initial consultation | Could apply to active General Medicine, Internal Medicine, Paediatrics or Child Healthcare offerings after clinic and Doctor approval. | Decide whether this is a bookable type, the expected eligibility and whether duration or pricing differs. |
| `follow_up` — Follow-up consultation | Could apply to participating offers of the same services where the Doctor accepts a follow-up. | Decide whether eligibility is generally bookable or requires prior-care verification. The current package only validates the offering/type relation. |
| No default assignment | General Medicine at Eastern Family Clinic currently has zero active assignments. | Leave it without Doctor/type eligibility until a canonical assignment exists and the clinic owner approves the offering. |

Hosted public offering inventory found one active Doctor assignment each for Kalmunai Child Healthcare, Kalmunai General Medicine, Batticaloa General Medicine, Batticaloa Internal Medicine, Batticaloa Paediatrics, and Eastern Family Clinic Paediatrics. These counts are current relationship evidence. They do not authorize any individual Doctor or type mapping.

System Admin should own catalog codes, labels and activation. The Administrator, clinic and Doctor owners should agree who approves the per-Doctor clinic-service mappings and who operates the approved RPCs. Database owner confirms catalog/grants, and Patient owner verifies the directory and booking flag rollout. Product owners also need to decide how inactive types affect existing appointments and whether eligibility should be rechecked for an existing typed appointment rescheduled within the same offering. The current reschedule contract preserves its original type and validates the slot and original offering.

Empty catalog and eligibility tables with the flag off are backward-compatible. Existing bookings remain nullable, existing RPC signatures remain, and no eligibility means the legacy booking rule is retained. An offering with mappings requires an active eligible type. Before activation, agree how Doctor appointment pages should present the new stored label alongside healthcare service. Disposable Patient pages already render the stored label; the Doctor detail still exposes healthcare service under its legacy consultation_type key.
