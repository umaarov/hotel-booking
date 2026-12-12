# A clash, reported

Maya's reservation R101, 12 December 2026. This app counts its changes as machine A, the front desk's offline tablet as B.

| Edit | Based on | Stored then | Answer |
| --- | --- | --- | --- |
| Maya's phone: late checkout | `{}` | `{}` | 200, version `{"A":1}` |
| Maya's phone: early check-in | `{}` | `{"A":1}` | 409 VersionStale |
| The tablet: extra bed | `{"B":1}` | `{"A":1}` | 409 EditClash |

R101 still says "late checkout". The `clashes` table holds both requests for the front desk.

**With a timestamp instead.** The last write would win. A tablet whose clock runs 200 ms fast would replace "late checkout" with "extra bed", with no error and no record. This was not run; it follows from the rule.
