# Numico Autopilot — roadmap

Bron: *Numico Autopilot 90 dagen, V2* (10 december 2026). Doel voor dag 90: **een zzp'er verwerkt een maand aan bonnen en bankmutaties en ziet precies welke uitgaven nog aandacht vragen.**

Werkwijze: **één fase tegelijk volledig afronden** (code, tests, documentatie, PR) voordat de volgende begint. Een fase is pas klaar als alle punten onder *Klaar als* aantoonbaar kloppen. De voortgang per taak staat in [`PROGRESS.md`](PROGRESS.md).

| Fase | Onderwerp | Plan-dagen | Uren | Prioriteit | Migraties |
|---|---|---|---|---|---|
| 0 | Technische fundering en bestaande problemen | 1–7 | 18 | P0 | `email_verified_at` |
| 1 | Achtergrondverwerking en queues | 8–14 | 14 | P0 | M1 |
| 2 | Bulk upload en automatische documentverwerking | 15–21 | 14 | P0 | — |
| 3 | Slimme controlelijst | 22–30 | 17 | P0 | — |
| 4 | Bankimport en automatische matching | 31–46 | 32 | P0 | M2 |
| 5 | Zelflerende regels | 47–53 | 14 | P0 | M3 |
| 6 | Automatische e-mailverwerking | 54–60 | 14 | P1 | M4 |
| 7 | Autopilot en praktijktesten | 61–90 | 52 | P0 + P2 | — |
| | **Totaal** | | **175** | | |

**Bij tijdgebrek** vervalt eerst automatische bevestiging (fase 7, P2), daarna e-mailinvoer (fase 6). Altijd behouden: startvoorwaarden, controlelijst, bankimport en tests.

**Grenzen voor de pilot:** één gebruiker per administratie, EUR, positieve aankoopbonnen, één betaling per bon. Creditnota's, deelbetalingen, meerdere btw-tarieven en vreemde valuta (let op: Vercel, AWS en OpenAI factureren in USD) blijven handwerk. Handmatige invoer blijft altijd beschikbaar. De pilot registreert uitgaven en voert nooit betalingen uit.

---

## Fase 0 — Technische fundering (dag 1–7)

**Doel:** wat kapot of riskant is, eerst oplossen. Zie [`TECHNICAL_AUDIT.md`](TECHNICAL_AUDIT.md).

**Klaar als (code):** wachtwoordherstel en e-mailverificatie werken en zijn getest · `insufficient_quota` stopt verdere aanroepen · prijspagina toont alleen bestaande functies · toegang tussen accounts getest · CI groen · geen bekende kwetsbaarheden · documentatie aanwezig.

**Klaar als (eigenaar):** hosting gekozen en back-up-herstel getest · AI-tegoed + budgetmelding · mailprovider · privacyverklaring en pilotafspraak · vijf testers geworven, met bank en exportformaat.

## Fase 1 — Achtergrondverwerking en queues (dag 8–14)

**Doel:** uitlezen gebeurt niet meer in het HTTP-verzoek maar in een Laravel-job, betrouwbaar en traceerbaar.

- Migratie **M1**: `receipts` + `source`, `batch_id`, `invoice_number`, `vendor_key`, `review_reason`, `confirmed_by_type`, `version` (standaard 1); tabellen `processing_runs`, `audit_events`, `exports`.
- Job `ExtractReceipt`, gedispatcht na de commit; claimt de juiste `version`; geen databasetransactie open tijdens de AI-aanroep.
- Retrybeleid: max. 3 pogingen met oplopende wachttijd, **alleen** bij `AiException::isTemporary()`. Quota → direct stoppen, bonnen wachtend, beheerder gewaarschuwd.
- Per AI-aanroep tokens en kosten in `processing_runs` (`input_tokens`, `output_tokens`, `cost_micros`).
- `POST /receipts/{id}/extract` wordt een veilige herstart met HTTP 202, achter een feature-schakelaar.
- Scheduler: achtergebleven uploads en verlopen claims opnieuw inplannen met dezelfde unieke taaksleutel.

**Klaar als:** met een **echte** queue-worker (niet `sync`) leveren een dubbele taak en een herstart van de worker precies één resultaat op · een oude taak overschrijft nooit een nieuwere correctie · kosten per bon komen uit de database · bestaande bonnen, totalen en exports zijn ongewijzigd (vergelijking aantallen en totalen per gebruiker vóór/na de migratie).

## Fase 2 — Bulk upload (dag 15–21)

**Doel:** maximaal 20 documenten tegelijk, met voortgang per bestand.

- Bulkselectie en slepen van meerdere bestanden; de frontend verstuurt max. 3 uploads tegelijk (`POST /receipts` blijft één bestand) en vraagt de batchstatus periodiek op.
- Opnieuw proberen per bestand; voortgang overleeft herladen (`batch_id`).

**Klaar als:** een test met 20 bestanden, waaronder één duplicaat en één onleesbare bon, eindigt met 18 bonnen ter controle, één duplicaatmelding en één mislukte bon met reden · herladen tijdens de batch behoudt de voortgang.

## Fase 3 — Slimme controlelijst (dag 22–30)

**Doel:** alleen de open vragen bovenaan, met reden, bewijs en correctiemogelijkheid.

- Controlelijst (`GET /review-items`) gegroepeerd per reden; bij elk item het bronbestand, de foutreden, correctie en handmatige bevestiging.
- **Nulmeting vóór dag 30** bij iedere tester: actieve minuten per 20 documenten in de huidige versie.
- Interne versie opleveren.

**Klaar als:** bestaande bonnen, totalen en exports zijn gelijk aan vóór fase 3 · nulmeting van alle testers vastgelegd.

## Fase 4 — Bankimport en matching (dag 31–46)

**Doel:** bankafschrift importeren en iedere uitgave vergelijken met de documenten.

- Migratie **M2**: `bank_imports`, `bank_transactions`, `receipt_matches`; definitieve koppeling in `receipts.bank_transaction_id` (nullable, uniek).
- Import van het gekozen formaat: bij voorkeur **CAMT.053** met unieke bankreferenties, anders de CSV van de meest gebruikte bank onder de testers. `POST /bank-imports/preview` en `/bank-imports/{id}/commit`: schemacontrole, voorvertoning, centen, overlap-detectie.
- Eén-op-één-koppeling; lijst met betalingen zonder bon. `POST /matches/{id}/accept` en `/reject`.
- Testers importeren 6–12 maanden historie.

**Klaar als:** dezelfde import tweemaal geeft geen dubbele transacties · tests voor gelijke bedragen, datumverschillen, vreemde valuta en gelijktijdige keuzes · een betaling bevestigt hoogstens één bon · twee passende afschrijvingen → gebruiker kiest, het bedrag telt één keer.

## Fase 5 — Zelflerende regels (dag 47–53)

**Doel:** leveranciersregels die voorstellen doen; nog niets automatisch bevestigen.

- Migratie **M3**: `automation_rules` (`vendor_key`, `category`, `max_cents`, `mode` = `suggest`, `version`, `enabled_at`); één actieve regel per leverancier per gebruiker.
- Gebruiker maakt regels aan, pauzeert en trekt ze in. Per voorstel de gebruikte regelversie in `audit_events`.
- Meting starten **zonder** automatische bevestiging.

**Klaar als:** iedere beslissing herleidbaar tot een regelversie · pauzeren/intrekken werkt direct · meting loopt.

## Fase 6 — E-mailverwerking (dag 54–60) · P1

**Doel:** pdf's en foto's doorsturen naar een uniek adres per gebruiker.

- Migratie **M4**: `inboxes` (`token_hash`, `revoked_at`), `inbound_deliveries` (uniek per inbox, event, bijlagenummer).
- Mailwebhook via dezelfde `IntakeService` als de upload. Webhookhandtekening en afzender verifiëren, aantallen en grootte begrenzen, bijlagen scannen, geen complete mailbox bewaren, geen documentinhoud loggen.

**Klaar als:** herhaalde bezorging geeft één bon · ingetrokken adres weigert · ongeldige bijlagen worden netjes geweigerd · **MVP opgeleverd met handmatige eindcontrole (dag 60).**

## Fase 7 — Autopilot en praktijktesten (dag 61–90)

**7a · dag 61–74 (P0):** voorstellen vergelijken met beslissingen; terugdraaien (`POST /receipts/{id}/undo` heropent met reden, exports als mogelijk verouderd markeren), foutmeldingen en een **centrale uitschakelknop**. Meten: correcties, doorlooptijd, kosten per document. Waarschuwen bij een taak > 10 min en bij 80% van het AI-maandbudget.

**7b · dag 75–83 (P2, alleen als de criteria gehaald zijn):** automatische bevestiging voor goedgekeurde regels. Alle voorwaarden: regel door de gebruiker geactiveerd voor een bekende leverancier met maximumbedrag · precies één passende EUR-afschrijving met exact tegengesteld bedrag · overeenkomende leverancier of unieke factuurreferentie · ≤ 3 dagen datumverschil · alle velden volledig en consistent · geen mogelijk duplicaat. De eerste 20 automatische resultaten per gebruiker achteraf controleren.

**Criteria om 7b te activeren:** ≥ 100 gecontroleerde, geschikte voorstellen waarvan ≥ 99 volledig juist · per regel ≥ 10 juiste voorbeelden op rij (historie telt mee) · geen dubbele bevestigingen, verkeerde eigenaren of onjuiste koppelingen. **Eén ernstige fout schakelt automatische bevestiging uit.**

**7c · dag 84–90 (P0):** herstel en uitschakeling testen · uitval bespreken met de vijf testers · per regel beslissen of die actief blijft · tijdwinst t.o.v. de nulmeting (streven: halvering) · betalingsbereidheid en prijs · foutenoverzicht en verbeterlijst.

**Opleveringen:** dag 30 interne versie · dag 60 bruikbare MVP · dag 90 besluit over uitbreiding en prijs. De pilot mag langer duren als er te weinig voorbeelden zijn.

## Later (buiten de 90 dagen)

Live bankkoppelingen, complete mailboxsync, WhatsApp, verkoopfacturen, grootboek, aangiften, meerdere gebruikers per administratie, koppelingen met boekhoudpakketten.
