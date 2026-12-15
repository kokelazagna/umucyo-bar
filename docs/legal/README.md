# Privacy and terms: drafts and open points

Date: 2026-12-15. Status: **drafts, not published** (closes the writing part of O38, not the review).
The texts live in [privacy.md](../../platform/resources/legal/privacy.md) and
[terms.md](../../platform/resources/legal/terms.md), and are shown at `/privacy` and `/terms`.

**How to finish them:** replace each text in [square brackets] in those two files. `{phone}` and `{email}` come from
`LANDING_WHATSAPP` and `LANDING_EMAIL`. While one bracket is left, a page is shown only on a development computer, with the open
points marked; online it answers "not found" and is linked nowhere.

These are drafts written from the app's real behaviour, not legal advice. Law read in the English text on the site of the
Data Protection Office (dpo.gov.rw), not in the Official Gazette; a lawyer must check it.

## The owner must give or decide

| # | Point | Proposed in the draft |
|---|---|---|
| 1 | Legal name, address, TIN | none |
| 2 | Final contact e-mail (the owner will replace the present one later) | present address in both texts and in `LANDING_EMAIL` |
| 3 | Where the server and backups are, and who sends e-mail | none; see "Law" below |
| 4 | VAT: the page says "Prices do not include VAT", invoices say "VAT not applicable" (D-109, D-115) | both, choose one |
| 5 | How bars pay (mobile money number, bank account) | none |
| 6 | Days before suspension, notice periods | 14 and 30 days |
| 7 | Keeping data after a bar leaves; backups; technical records; messages | 90 days; 3 months; 30 days; 12 months |
| 8 | Years to keep invoices | accountant to say |
| 9 | Refunds, limit of responsibility, court | in brackets, lawyer to confirm |

## Law No 058/2021 of 13/10/2021: what to do before real customers sign up

- **Register** with the Data Protection Office as data controller and data processor (Art. 29–30).
- **Store in Rwanda**, or hold a certificate that allows storage abroad (Art. 50). This affects the choice of server: the cheap
  servers abroad in the deployment plan would need it.
- **Data protection officer**: ask the office or a lawyer whether one is required (Art. 40).
- **Written contract with each processor** (Art. 4), for example the hosting company. Terms §7 is our contract with the bars.
- **Breaches**: authority within 48 hours, written report within 72 hours (Art. 43–44).
- **Requests from people**: answer within 30 days (Art. 19, 20, 23, 24).

## What the app does not do yet

- Sign-up asks people to accept the terms and records which text, who, when and from where (`terms_acceptances`, D-129). Not yet: bars
  opened by the super admin, and asking owners again when the terms change.
- No tool deletes one person or a whole bar. Records are only switched off, and names also stay in the activity history. The
  deletion promised in the texts would be done by hand until a tool exists.
- HTTPS and encrypted backups are planned for the server, not running. Keep those lines in brackets until they are.
- The texts are in English only. A Kinyarwanda version is recommended.
