# Published COD reference artifact

`CommonRecord5.0d.xsd` is the unmodified U.S. Department of Education Common Record schema downloaded from the [official 5.0d attachment](https://fsapartners.ed.gov/sites/default/files/attachments/2025-11/CommonRecord5.0d.xsd), linked by the [schema publication](https://fsapartners.ed.gov/knowledge-center/library/technical-specifications-schemas/2025-11-25/cod-common-record-xml-schema-version-50d). Reviewed on 2026-12-01 against the July 2026 edition of the [2026–27 COD technical reference, Volume 2](https://fsapartners.ed.gov/sites/default/files/2026-02/2627CODTechRefVol2v2.pdf).

| Property | Reviewed value |
| --- | --- |
| Schema edition | 5.0d |
| Namespace | `http://www.ed.gov/FSA/COD/2025/v5.0d` |
| Original byte count | 68,063 |
| SHA-256 | `ea2499bd68a4c5fe50e93e90992b6cc20c6c35b16fa7dcce819d28b3a3622954` |
| Reviewed Pell exchange year | 2026–27, expressed as `2027` in the COD award-year field |

Preserve these bytes, including line endings. `CodSchemaCatalog` verifies the digest before offline validation. Updating a schema requires reviewing its official annual applicability, namespaces, message classes, field order, source indicators, processing rules and regression fixtures. Do not replace this reference with a locally invented or reduced schema. References to external entities and schemas are never fetched from submitted files.

This artifact supplies a wire contract. Schema validity does not qualify a student's eligibility, establish an award, verify cash, prove transfer or mean that COD accepted a record. See the [federal exchange implementation boundary](../../../docs/federal-exchange.md) and [full Pell completion plan](../../../docs/pell-completion-plan.md).


Current processing rules supplement this unchanged schema. The [technical-reference publication notice](https://fsapartners.ed.gov/knowledge-center/library/technical-specifications-schemas/2026-02-27/2026-2027-cod-technical-reference-november-2026-update) says not to send `ProgramAttendanceBeginDate`. The outgoing Pell writer rejects it, while the private response reader preserves an actual earlier value. School Pell numbers are limited to 1–20, school sequences to 1–65, and initial amounts must be positive; subsequent replacement amounts can be zero. Initial-versus-maintenance qualification requires actual prior submission/checkpoint history: anticipated maintenance still uses sequence1. The wire codec intentionally does not infer this history, and the actual-report adapter qualifies initial positivity against genuine retained local checkpoints plus explicit complete-inventory qualification. XSD-valid values outside these business rules must not be mistaken for qualified operational submissions. The genuine financial inventory now supplies actual disbursement/replacement preparation, rejected-sequence retries and accepted checkpoints through the protected exchange lifecycle. Earlier-rejection resolution, corrected/agency checkpoints and downward reconciliation remain open.


## Published 5.0e source for 2027–28 qualification

Reviewed December 2, 2026 against FSA’s [announcement](https://fsapartners.ed.gov/knowledge-center/library/electronic-announcements/2026-12-02/cod-common-record-xml-schema-version-50e-now-available) and [schema publication](https://fsapartners.ed.gov/knowledge-center/library/technical-specifications-schemas/2026-12-02/cod-common-record-xml-schema-version-50e). The original unmodified [5.0e XSD](https://fsapartners.ed.gov/sites/default/files/attachments/2026-12/CommonRecord5.0e.xsd) and [change log](https://fsapartners.ed.gov/sites/default/files/2026-11/SchemaChangeLog50e.xlsx) are retained beside 5.0d.

| Source | Bytes | SHA-256 |
| --- | --- | --- |
| `CommonRecord5.0e.xsd` | 69,854 | `7dc5723dd19afc7b4115f52037e48e11ad3f505c809bcccc7aaa2e7f427d6b49` |
| `SchemaChangeLog50e.xlsx` | 18,884 | `49ca30cd887f22dc66940da664972845ae4db34ba4fb61dd4c9ec206652636f7` |

The actual namespace is `http://www.ed.gov/FSA/COD/2026/v5.0e`. After spring implementation it applies to 2027–28 Common Records and all-year web/unsolicited responses. Direct responses to earlier-year submissions retain the submission’s schema version. The new namespace and Direct Loan changes require qualification; unchanged named Pell types alone cannot prove application compatibility.

Both original XSDs now supply explicit pinned offline validation. The codec can encode either version and verifies a direct response against its submitted version. A qualified independent web observation can retain 5.0e against an original 5.0d identity; its incoming protocol stays explicit through encrypted custody, review and protected history. The current 2026 business adapter retains its outgoing 5.0d default and both historical source files remain unchanged. Complete future-year business rules/message classes/amounts, wider unsolicited families and institutional/live acceptance remain unqualified; schema support enables no future-year funding.
