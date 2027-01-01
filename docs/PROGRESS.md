# Voortgang Numico Autopilot

Vink een taak pas af als die **aantoonbaar** werkt: een geautomatiseerde test, een herhaalbare controle of een vastgelegde meting. Zet bij afgevinkte taken het bewijs erachter. Toelichting per fase: [`AUTOPILOT_ROADMAP.md`](AUTOPILOT_ROADMAP.md).

Legenda: `[x]` klaar en geverifieerd · `[ ]` open · **(eigenaar)** vraagt een beslissing, account of betaling buiten de code.

---

## Fase 0 — Technische fundering (dag 1–7)

### Code (branch `feature/autopilot-foundation`)
- [x] Volledige technische audit → `docs/TECHNICAL_AUDIT.md`
- [x] `insufficient_quota`: geen herhaalde aanroepen, bon blijft wachten, circuit breaker, beheerder gewaarschuwd via log — `AdministrationTest::test_exhausted_quota_*`, `test_quota_pause_expires_*`
- [x] AI-fouten geclassificeerd (`AiException`: tijdelijk / configuratie) — `test_temporary_provider_failures_*`, `test_invalid_api_key_*`
- [x] Wachtwoordherstel (backend + pagina's) — `AuthTest::test_password_reset_*`, `test_forgot_password_*`
- [x] E-mailverificatie (signed link, opnieuw versturen, banner) — `AuthTest::test_email_verification_*`, `test_verification_mail_*`
- [x] Minimaal 10 tekens; aanhef en leeftijd optioneel — `AuthTest::test_registration_*`
- [x] Rate limits op login, registratie en herstel — `AuthTest::test_login_is_rate_limited`
- [x] Tokens verlopen (30 dagen)
- [x] Bug: HTTP 500 bij e-mail met hoofdletters — `AuthTest::test_registration_validates_input`
- [x] Bug: HTTP 500 bij niet-ingelogde API-aanroep zonder Accept-header — `AuthTest::test_api_errors_are_json_*`
- [x] Toegang tussen accounts getest — `RegressionFlowTest::test_no_route_exposes_*`
- [x] Prijspagina toont alleen bestaande functies
- [x] Queue-time-outs volgens plan (100 / 120 / 150 / 180) en `after_commit`
- [x] CORS-origins en trusted proxies via env
- [x] Productiebuild valt niet meer terug op `https://backend.test` — 0 treffers in de bundle
- [x] Regressietests registratie → login → upload → AI → bevestiging → export — `RegressionFlowTest::test_full_pilot_flow_*`
- [x] Tests kunnen nooit een betaalde API aanroepen (`Http::preventStrayRequests` globaal)
- [x] TypeScript, lint (0 fouten) en productiebuild
- [x] GitHub Actions: tests, lint, build, secret-scan — lokaal gesimuleerd op schone checkout
- [ ] GitHub Actions: eerste groene run op GitHub — **geblokkeerd**: de eerste run (10 dec) startte niet: "account is locked due to a billing issue". Geen codefout; alle drie de jobs slagen op een schone lokale checkout.
- [ ] **(eigenaar)** Betalingsprobleem van het GitHub-account oplossen (Settings → Billing), daarna de workflow opnieuw starten
- [x] Geen secrets in de repository of de Git-historie
- [x] Afhankelijkheden: 0 bekende kwetsbaarheden (composer en npm)
- [x] `docs/ARCHITECTURE.md`, `docs/AUTOPILOT_ROADMAP.md`, `docs/PROGRESS.md`, `docs/SETUP_AND_SERVICES.md`, `CLAUDE.md`
- [x] Visuele controle publieke pagina's (prijzen, login, registratie, wachtwoord vergeten/herstellen) op 1440 px en 600 px — headless Chrome tegen de productiebuild
- [ ] Visuele controle van de verificatiebanner in het dashboard (vereist ingelogde sessie tegen een draaiende backend)
- [x] Account en alle data laten verwijderen door de gebruiker (privacy-eis uit het plan; vóór de eerste pilotgebruiker) — `DELETE /api/user` met wachtwoord, max. 5 per minuut; verwijdert bonnen, originele bestanden, chatgeschiedenis, tokens en hersteltokens; knop onder Accountinstellingen — `AccountDeletionTest` (6 tests, incl. ander account onaangetast, verkeerd wachtwoord verwijdert niets, rate limit). Nog niet visueel gecontroleerd met een ingelogde sessie
- [ ] **(eigenaar)** Privacyverklaring vermeldt dat gebruikers hun account en gegevens zelf kunnen verwijderen

### Eigenaar
- [x] **(eigenaar)** Hosting voor de API gekozen — Laravel Cloud, app `numico`, omgeving `production` (eu-central-1), push-to-deploy vanaf `main`, deploy-commando `php artisan migrate --force`; database-schema `production`, cache Valkey (`CACHE_STORE=redis`), queue `database`
- [x] **(eigenaar)** Backend deployen; `VITE_API_BASE_URL` in Vercel, `CORS_ALLOWED_ORIGINS` + `FRONTEND_URL` in de backend — bewijs 23 dec: productiebundle van mynumico.com bevat `https://api.mynumico.com`; `GET /up` → 200; `GET /api/user` zonder token → 401 JSON; eigenaar heeft via mynumico.com een nieuw account aangemaakt, is ingelogd, heeft de AI-assistent gebruikt en een bon geüpload
- [ ] **(eigenaar)** Database, opslag, worker en scheduler controleren in die omgeving — opslag ✔ (23 dec): privébucket `numico-receipts-production` (Cloudflare R2, jurisdictie EU) als schijf `s3`, `RECEIPTS_DISK=s3`; schrijven met `writeOptions()`, teruglezen en verwijderen geslaagd op productie. Vóór die datum stonden bonbestanden op de tijdelijke schijf: van de 2 bestaande bonnen ontbreekt het origineel (gegevens in de database bestaan nog). Worker en scheduler ✔ (23 dec): hibernatie uit, scheduler aan op de app-instance, 1 worker `queue:work database --tries=3 --timeout=120`; testtaak binnen 15 s verwerkt, 0 mislukte jobs, `receipts:recover-extractions` elke minuut ingepland. Open: back-upherstel testen
- [ ] **(eigenaar)** Mail: productie stond op `MAIL_MAILER=log` (23 dec). Resend gekoppeld (domein `mynumico.com` geverifieerd, afzender `no-reply@mynumico.com`); `resend/resend-php` toegevoegd. Open: echte herstel- en verificatiemail ontvangen na deploy
- [ ] **(eigenaar)** Back-up maken én herstel testen
- [ ] **(eigenaar)** Maandbudget met melding bij 80% in OpenAI — tegoed is aangevuld (de assistent antwoordt live, 23 dec); budgetmelding nog niet bevestigd
- [ ] Eén echte bon live uitlezen (ook het model `gpt-6-luna` controleren) — bon is geüpload op 23 dec; nog bevestigen dat het uitlezen zelf slaagde
- [ ] **(eigenaar)** Mailprovider met geverifieerd afzenderdomein; één echte herstelmail en verificatiemail ontvangen
- [ ] **(eigenaar)** Privacyverklaring (OpenAI als subverwerker, opslaglocatie, bewaartermijn) publiceren
- [ ] **(eigenaar)** Korte schriftelijke pilotafspraak
- [ ] **(eigenaar)** Vijf pilotgebruikers geworven; bank en exportformaat per tester bekend
- [x] PR `feature/autopilot-foundation` gereviewd en gemerged — PR #3 (`be41214`)

## Fase 1 — Achtergrondverwerking en queues (dag 8–14)

Branch `feature/fase-1-achtergrondverwerking`. Alles staat achter `RECEIPTS_ASYNC_EXTRACTION` (standaard uit); zonder schakelaar werkt de app zoals voorheen.

- [x] Migratie M1 (receipts-kolommen, `processing_runs`, `audit_events`, `exports`) — additief: `migrate --pretend` toont alleen `add column`, `create table` en `create index`; `down()` leeg. Lokale database 23 dec: aantallen en totalen per gebruiker, status en valuta vóór en na identiek; bestaande bonnen krijgen `version` 1
- [x] `ExtractReceipt`-job, gedispatcht na commit, claimt versie — `BackgroundExtractionTest::test_job_reads_receipt_for_review_and_records_tokens_and_cost`, `test_a_job_does_not_start_while_another_holds_a_valid_claim`
- [x] Retry: max. 3, oplopende wachttijd (30 s, 120 s), alleen bij tijdelijke fouten; quota stopt direct — `test_temporary_failures_are_retried_with_delay_then_marked_failed`, `test_quota_stops_at_once_and_keeps_the_receipt_waiting`, `test_invalid_ai_output_marks_failed_without_retry`
- [x] Tokens en kosten per AI-aanroep in `processing_runs`, ook in de synchrone route — `test_job_reads_receipt_for_review_and_records_tokens_and_cost`, `test_with_the_switch_off_upload_and_extract_stay_synchronous_and_are_measured`, `test_cost_stays_empty_without_configured_prices`
- [x] Extract-route → HTTP 202, achter feature-schakelaar; een herhaald verzoek plant niets extra in — `test_upload_queues_one_job_and_repeated_extract_requests_do_not_queue_more`, `test_extract_request_for_a_failed_receipt_queues_a_new_version`
- [x] Scheduler herstelt achtergebleven uploads en verlopen claims (`receipts:recover-extractions`, elke minuut) — `test_recovery_requeues_only_stuck_receipts`, `test_recovery_does_nothing_while_background_extraction_is_off`
- [x] Test met echte worker: dubbele taak + herstart = één resultaat — 23 dec lokaal: `queue:work` op de databasequeue, kopie van de database, lokale nep-OpenAI-server. 3× ingepland → 2 taken (unieke sleutel); worker A hard gestopt tijdens de AI-aanroep; de geforceerde dubbele taak stopte zonder AI-aanroep (claim); na `retry_after` nam de herhaalde taak het over → status `review`, 1× `extracted`, kosten 2800 micro-USD, 0 mislukte jobs. Ook gedekt door `test_an_expired_claim_from_a_crashed_worker_is_taken_over`, `test_the_same_job_twice_gives_one_ai_call_and_one_result`
- [x] Oude taak overschrijft nooit een nieuwere correctie — `test_an_old_job_never_overwrites_a_newer_correction`, `test_a_result_arriving_after_a_correction_during_the_ai_call_is_discarded`, `test_failed_handler_only_touches_the_current_unfinished_version`
- [x] Toegang vanuit een ander account op de nieuwe en gewijzigde routes — `test_other_accounts_cannot_view_or_queue_receipts`
- [x] Frontend wacht bij HTTP 202 op het resultaat (`GET /receipts/{id}` elke 2 s, max. 6 min) — lint en build groen
- [x] End-to-end op productie via de API (23 dec, tijdelijk testaccount, fictieve PDF-bon): upload → HTTP 201 `processing` → na 7 s `review`; leverancier, datum 2026-12-15, EUR, 1210 en 210 cent juist uitgelezen; `processing_runs` 390/74 tokens; events `extraction_queued`, `extracted`; download byte voor byte gelijk (sha256); testaccount kon bon 1 en 2 niet lezen (404); daarna verwijderd via `DELETE /api/user` → account, bon, runs, audit, tokens en bucketbestanden weg, overige data ongewijzigd
- [ ] Frontend-polling visueel doorlopen in de browser (API-pad hierboven bewezen)
- [x] Bug gevonden tijdens de end-to-end test: alle `throttle`-limieten van één gebruiker of IP deelden één teller, waardoor pollen het verwijderen van het account blokkeerde (429). Elke limiet heeft nu een eigen naam — `RateLimitTest` (5 tests; 4 falen zonder de oplossing)
- [ ] API en worker lezen dezelfde privébestanden, ook na herstart — worker las de bon uit de bucket en de API leverde hem identiek terug (23 dec); "na herstart" nog te herhalen na de volgende deploy — **(eigenaar)** te controleren in de hostingomgeving, zie `SETUP_AND_SERVICES.md` §5
- [x] **(eigenaar)** Worker en scheduler laten draaien, daarna `RECEIPTS_ASYNC_EXTRACTION=true` — productie 23 dec (zie fase 0). Open: modelprijzen `OPENAI_PRICE_*` invullen voor kosten per bon
- [ ] CI groen op GitHub (geblokkeerd door het betalingsprobleem van het account, zie fase 0)

Bekend: `AdministrationTest::test_receipt_flow_uses_configured_private_disk_including_zip_export` faalt alleen op Windows. PHP negeert daar `chmod 0600`, dus de nepschijf meldt `public`. Dat gebeurt ook op `main`; op Linux slaagt de test.

## Fase 2 — Bulk upload (dag 15–21)
Branch `feature/fase-2-bulk-upload`. `POST /receipts` blijft één bestand, met een optionele `batch_id`; nieuw is `GET /receipts/batches/{batch}` (eigen limiet `batch-status`, 60/min). Geen migratie: `receipts.batch_id` bestond al sinds M1.

- [x] Meerdere bestanden kiezen/slepen (max. 20), max. 3 gelijktijdige uploads. De server weigert de 21e nieuwe bon in een batch; duplicaten tellen niet mee — `BulkUploadTest::test_a_batch_accepts_at_most_twenty_new_receipts_and_duplicates_do_not_count`. Browsertest 23 dec (headless Chrome, lokale stack met worker en nep-OpenAI): 6 bestanden in één keer gekozen
- [x] Voortgang per bestand, opnieuw proberen per bestand. In de browsertest: 3× `Controleren`, 1× `Staat al in je administratie` met knop naar de bestaande bon, 1× `Uitlezen mislukt` met reden en knop `Opnieuw`, 1× leeg bestand al in de browser geweigerd (`Dit bestand is leeg.`, geen API-aanroep). 5 uploads, 4 batchstatus-aanvragen
- [x] Voortgang overleeft herladen (`batch_id` in `localStorage` per gebruiker). Browsertest: na herladen dezelfde 6 regels en dezelfde samenvatting; `Openen` toont de bon met uitgelezen gegevens
- [x] Toegang vanuit een ander account en ongeldige batch-id — `test_batch_status_is_owned_and_validated`; losse upload zonder batch ongewijzigd — `test_single_upload_without_batch_still_works`
- [x] Test: 20 bestanden met één duplicaat en één onleesbare bon → 18 ter controle, 1 duplicaatmelding, 1 mislukt met reden, 19 AI-aanroepen — `test_twenty_files_with_one_duplicate_and_one_unreadable_receipt`
- [x] `php artisan test` 77 geslaagd (1 bekende Windows-test, zie fase 1), `npm run lint` en `npm run build` groen, `composer audit` en `npm audit` schoon — 23 dec
- [x] Bulkupload op productie (23 dec, deploy 17, tijdelijk testaccount, fictieve PDF-bonnen): 4 uploads in één batch → 3× HTTP 201, de kopie gaf de bestaande bon terug; via `GET /receipts/batches/{batch}` na 12 s alle 3 `review` met juiste leverancier en totaal (1210, 2420, 605 cent); zonder token 401, ongeldige batch-id 404; live website bevat het nieuwe uploadscherm. Daarna verwijderd via `DELETE /api/user`: account, runs, audit en bucketbestanden weg, 0 mislukte jobs, overige 2 bonnen en totalen ongewijzigd
- [ ] CI groen op GitHub (geblokkeerd door het betalingsprobleem van het account, zie fase 0)

## Fase 3 — Slimme controlelijst (dag 22–30)
Branch `feature/fase-3-controlelijst`. Geen migratie: de redenen worden bij het opvragen berekend (`App\Services\ReviewReasons`), niet opgeslagen. Uitleg per reden: `ARCHITECTURE.md`, "Controlelijst".

- [x] `GET /review-items`, gegroepeerd per reden, in vaste volgorde (mislukt → nog niet uitgelezen → ontbreekt → mogelijk dubbel → btw → datum → valuta → AI twijfelt → klaar). Elke bon staat één keer in de lijst, onder de eerste reden, met al zijn redenen erbij. Eigen rate limit `review-items` (60/min) — `ReviewItemsTest::test_open_receipts_are_grouped_by_their_first_reason_in_priority_order`, `test_vat_is_flagged_only_when_it_cannot_match_the_total`
- [x] Toegang vanuit een ander account: ziet de bonnen niet en telt ze ook niet als dubbel. Zonder login 401 — `test_other_accounts_never_see_or_match_each_others_receipts`, `test_the_list_requires_a_login`
- [x] Per item: bronbestand, foutreden, correctie, handmatige bevestiging. `Controleren` opent het bestaande controlescherm (origineel, AI-waarschuwingen, de reden uit de lijst, velden, bevestigen); na bevestigen verdwijnt de bon uit de lijst — `test_correcting_and_confirming_an_item_removes_it_from_the_list`. Browsertest 23 dec (headless Chrome, lokale stack): 13 open bonnen in 7 groepen; bij `Garage Noord` de melding "Btw past niet bij het totaal", btw gecorrigeerd en opgeslagen → 12 open; `Bon #15 bekijken` bij een mogelijk dubbele bon opent de al gecontroleerde bon
- [x] Bestaande bonnen, totalen en exports ongewijzigd: de lijst twee keer opvragen laat `receipts`, `audit_events`, `processing_runs` en de samenvatting (totalen per valuta en categorie) byte voor byte gelijk; export werkt — `test_reading_the_list_changes_no_receipt_total_or_export`
- [x] `php artisan test` 83 geslaagd (1 bekende Windows-test, zie fase 1), `npm run lint` en `npm run build` groen, `composer audit` en `npm audit` schoon — 23 dec
- [x] Controlelijst op productie (23 dec, deploy 19, tijdelijk testaccount, 2 fictieve PDF-bonnen): een bon met 4,00 btw op 10,00 kwam onder "Btw past niet bij het totaal" (de AI-waarschuwing staat erbij), een correcte bon onder "Klaar om te bevestigen"; geen opslagpad in de API, zonder login 401. In de browser op mynumico.com: menu Controleren, melding in het controlescherm, btw gecorrigeerd en opgeslagen → 1 open bon. Daarna verwijderd via `DELETE /api/user`: account, runs, audit en bucketbestanden weg, 0 mislukte jobs; de 2 bestaande bonnen (totalen en btw) en 0 exports gelijk aan vóór de test
- [ ] **Nulmeting** bij iedere tester (actieve minuten per 20 documenten) — vóór dag 30 — **(eigenaar)**
- [ ] Interne versie opgeleverd — **(eigenaar)**, na de nulmeting

## Fase 4 — Bankimport en matching (dag 31–46)
Fase 4a (import) en 4b (koppelen) zijn live. Formaatkeuze eigenaar 23 dec: CSV. De eigenaar bankiert bij Revolut en ABN AMRO; de kolommen van Revolut komen uit de eigen export van de eigenaar, en voor ABN AMRO is TXT gekozen (vaste indeling). Ondersteund: Revolut, ING, Rabobank (CSV) en ABN AMRO (TXT). Uitleg: `ARCHITECTURE.md`, "Bankimport".

- [x] Migratie M2 (`bank_imports`, `bank_transactions`, `receipt_matches`, `receipts.bank_transaction_id`): alleen nieuwe tabellen, plus één optionele kolom met unieke index op `receipts`. Geen foreign key op `receipts`, omdat SQLite dan de hele tabel opnieuw opbouwt; zo gezien met `migrate --pretend` en daarna aangepast. `--pretend` toont nu alleen `alter table "receipts" add column` en `create unique index`. Lokaal 23 dec, met back-up vooraf: bonnen, totalen en btw per gebruiker vóór en na gelijk (`3 confirmed EUR 2 9681 1617`, 3 gebruikers)
- [x] CSV-import: schemacontrole, voorvertoning, centen, overlap. Een voorvertoning schrijft geen transacties. Een fout in één regel weigert het hele bestand, met regelnummer en reden. Windows-1252 en BOM worden gelezen, komma én puntkomma ook — `BankImportTest::test_ing_export_is_previewed_without_saving_and_committed_in_whole_cents`, `test_rabobank_export_keeps_signs_and_foreign_currency_separate`, `test_unknown_or_broken_files_are_rejected_whole_with_a_clear_reason`, `test_windows_1252_files_and_byte_order_marks_are_read_as_utf8`, `test_amounts_are_parsed_to_cents_without_rounding`
- [x] Dezelfde import tweemaal = geen dubbele transacties, ook bij een overlappende periode, twee voorvertoningen van één bestand en twee gelijke betalingen op één dag — `test_the_same_import_twice_and_an_overlapping_period_add_no_duplicates`, `test_committing_twice_or_two_previews_of_one_file_never_doubles_transactions`, `test_two_identical_payments_on_one_day_stay_two_transactions`
- [x] Toegang vanuit een ander account (404 bij bevestigen, lege lijsten), login verplicht, opruimen van oude voorvertoningen, account verwijderen wist bankgegevens — `test_other_accounts_cannot_see_or_commit_each_others_imports`, `test_bank_routes_require_a_login`, `test_old_previews_are_pruned_and_committed_imports_kept`, `test_deleting_the_account_removes_its_bank_data_and_keeps_others`
- [x] Revolut (Nederlandse en Engelse kopregel; niet-voltooide betalingen overgeslagen; kosten als eigen regel) en ABN AMRO TXT (zonder kopregel, `.TAB`, Windows-1252, naam en IBAN uit de omschrijving, geen dubbelen bij opnieuw importeren) — `test_revolut_export_in_dutch_imports_completed_payments_and_keeps_fees_apart`, `test_revolut_export_in_english_is_read_the_same_way`, `test_abn_amro_txt_export_without_header_is_read_with_counterparty_and_no_duplicates`. Browsertest met fictieve Revolut-CSV: "Revolut · 4 nieuw · 4 uitgaven · 1 nog niet voltooid (overgeslagen)" → 4 geïmporteerd
- [x] Pagina Bank (`/dashboard/bank`). Browsertest 23 dec (headless Chrome, lokale stack, fictieve ING-CSV): voorvertoning "5 nieuw · 4 uitgaven" → importeren → 5 transacties, filter Uitgaven → 4. Zelfde bestand opnieuw → "0 nieuw · 5 al geïmporteerd" en importknop uit
- [x] `php artisan test` 98 geslaagd (1 bekende Windows-test), `npm run lint` en `npm run build` groen, `composer audit` en `npm audit` schoon — 23 dec
- [x] Revolut-kolommen gecontroleerd met de export van de eigenaar (23 dec)
- [ ] ABN AMRO TXT, ING en Rabobank controleren met een echte export (de indeling is niet openbaar gepubliceerd; die van ABN AMRO komt uit twee open-sourceparsers) — **(eigenaar)**
- [x] Import op productie (23 dec, deploy 22, tijdelijk testaccount, fictieve bestanden). Migratie M2 gedraaid; de 2 bestaande bonnen (6047 cent, btw 895) zijn ongewijzigd en `bank_transaction_id` is overal leeg. Revolut: 4 nieuw en 1 overgeslagen; opnieuw 0 nieuw en 4 dubbel. ABN AMRO `.TAB`: 3 regels, naam en IBAN uit de omschrijving. ING: 5 regels. PDF geweigerd, zonder login 401, vingerafdruk niet zichtbaar in de API. In de browser op mynumico.com: 12 transacties; hetzelfde ABN-bestand opnieuw gaf "0 nieuw · 3 al geïmporteerd" met de knop uit. Daarna verwijderd via `DELETE /api/user`. Gevonden en opgelost: Engelse foutmeldingen (`DutchMessagesTest`) en lange ABN-omschrijvingen die over het bedrag liepen
- [x] Eén-op-één-koppeling; accept/reject/ontkoppelen. Een betaling bevestigt hoogstens één bon en een bon heeft hoogstens één betaling (unieke `receipts.bank_transaction_id` plus vergrendeling); een afgewezen of ontkoppeld paar komt niet terug; voorstellen veranderen geen bon of totaal — `MatchingTest::test_a_payment_confirms_at_most_one_receipt`, `test_a_receipt_keeps_one_payment_and_can_be_unlinked`, `test_a_rejected_suggestion_does_not_come_back`, `test_only_receipts_with_read_or_confirmed_amounts_are_matched`
- [x] Twee passende afschrijvingen → gebruiker kiest, het bedrag telt één keer (samenvatting van `/api/receipts` gelijk voor en na koppelen) — `test_two_fitting_payments_the_user_picks_one_and_the_amount_counts_once`
- [x] Lijst met betalingen zonder bon: filter "Afschrijvingen zonder bon" (`/bank-transactions?direction=unmatched`) en tellers in het blok Koppelen — zelfde test
- [x] Tests: gelijke bedragen, datumverschillen (venster 5 dagen vóór tot 35 dagen na de bondatum, grenzen getest), vreemde valuta (USD-bon alleen met USD-betaling), gelijktijdige keuzes (tweede keuze 409; de database weigert een tweede bon op dezelfde betaling) — `test_a_payment_with_the_same_amount_and_a_close_date_is_suggested`, `test_foreign_currency_only_matches_a_payment_in_the_same_currency`, `test_simultaneous_choices_are_stopped_by_the_database`, `test_the_vendor_name_in_the_bank_text_ranks_a_payment_higher`
- [x] Toegang vanuit een ander account (404 bij koppelen, afwijzen, ontkoppelen; nooit voorstellen met andermans betalingen), login verplicht, account verwijderen wist koppelingen — `test_other_accounts_never_see_match_or_decide_each_others_payments`, `test_matching_routes_require_a_login`, `test_deleting_the_account_removes_links_and_suggestions`
- [x] Browsertest 23 dec (headless Chrome, lokale stack, fictieve ING-CSV): na import 8 voorstellen → "Koppelen" bij Bakker Jansen → melding, "1 gekoppeld", in de lijst "#15 Bakker Jansen · Ontkoppelen" → ontkoppelen → "0 gekoppeld" en het paar niet terug
- [x] `php artisan test` 113 geslaagd (1 bekende Windows-test), `npm run lint` en `npm run build` groen, `composer audit` en `npm audit` schoon — 23 dec
- [x] Koppelen op productie (23 dec, deploy 24, tijdelijk testaccount met 3 ingevoegde bonnen, zonder OpenAI-aanroep, en een fictieve ING-CSV). Voorstellen: Bakker € 8,45 ↔ 2 passende afschrijvingen (met melding "alternatief"), Testwinkel € 12,10 ↔ 1; de USD-bon van 20,00 kreeg de EUR-afschrijving van 20,00 niet. Tweede betaling kiezen → 200, nogmaals → 200, de andere betaling voor dezelfde bon → 409 "Deze bon is al aan een andere betaling gekoppeld.", afgewezen voorstel accepteren → 422, gekoppeld voorstel afwijzen → 422, onbekend id → 404, zonder login 401. Samenvatting van `/api/receipts` gelijk vóór en na koppelen; filter "zonder bon" 4 afschrijvingen; vingerafdruk niet zichtbaar. In de browser op mynumico.com: "#9 Bakker Jansen · Ontkoppelen" → ontkoppelen → "0 gekoppeld" en alleen het andere paar als voorstel. Daarna verwijderd via `DELETE /api/user`: 2 gebruikers, 2 bonnen (6047 cent, btw 895, geen koppeling), 0 bankgegevens, 0 koppelingen, 0 failed_jobs
- [ ] Pilot gestart met voorstellen; testers importeren 6–12 maanden historie

## Fase 5 — Zelflerende regels (dag 47–53)
Live sinds deploy 26 (23 dec). Uitleg: `ARCHITECTURE.md`, "Regels per leverancier".

- [x] Migratie M3 (`automation_rules`): alleen een nieuwe tabel. `--pretend` toont alleen `create table "automation_rules"` en twee indexen. Lokaal 23 dec, met back-up vooraf: bonnen, totalen en btw per gebruiker vóór en na gelijk (`3 confirmed EUR 2 9681 1617`, 3 gebruikers). Eén regel per leverancier die niet is ingetrokken, afgedwongen met een unieke index op `(user_id, active_key)`; een ingetrokken regel blijft bewaard — `RulesTest::test_one_rule_per_vendor_until_it_is_revoked`
- [x] Regels aanmaken, wijzigen (nieuwe versie), pauzeren, hervatten, intrekken; pauzeren en intrekken werken direct, want regels worden bij iedere aanvraag opnieuw opgezocht — `test_pausing_and_revoking_take_effect_immediately`, `test_a_changed_rule_is_a_new_version_and_its_measurement_starts_again`
- [x] Een regel stelt alleen een categorie voor bij bonnen met status `review` (maximum alleen voor positieve EUR-bedragen) en bevestigt of wijzigt nooit zelf een bon — `test_a_rule_suggests_its_category_only_for_matching_receipts_in_review`
- [x] Regelversie vastgelegd bij ieder voorstel (`rule_suggested` na het uitlezen) en iedere beslissing (`rule_decision` bij bevestigen, met voorgestelde en gekozen categorie en `accepted`/`changed`) — `test_every_decision_is_recorded_with_the_rule_version_and_measured`, `test_a_background_extraction_records_which_rule_version_will_suggest`
- [x] Meting gestart zonder automatische bevestiging: per regel juist/totaal en per versie het aantal juiste voorstellen op rij (nodig voor fase 7b). Numico stelt regels voor uit de eigen gecontroleerde bonnen (3 op rij met dezelfde categorie) maar maakt ze niet zelf — `test_numico_proposes_rules_from_confirmed_history_but_creates_none`
- [x] Toegang vanuit een ander account (404, geen voorstellen met andermans regels), login verplicht, account verwijderen wist regels — `test_other_accounts_cannot_see_use_or_change_each_others_rules`, `test_rule_routes_require_a_login`, `test_deleting_the_account_removes_its_rules`
- [x] Pagina Regels (`/dashboard/regels`). Browsertest 23 dec (headless Chrome, lokale stack, fictieve bonnen): voorstel "Koffiebar Centraal → Horeca, 3 bonnen op rij" → overnemen (maximum € 7) → regel actief; bon in Controleren toont "Ingevuld door je regel" met categorie Horeca → opslaan → meting "1 van 1 juist"; pauzeren → "Gepauzeerd"; maximum wijzigen → "Versie 2", reeks 0; intrekken → regel weg, "1 ingetrokken regel bewaard"
- [x] `php artisan test` 124 geslaagd (1 bekende Windows-test), `npm run lint` en `npm run build` groen, `composer audit` en `npm audit` schoon — 23 dec
- [x] Regels op productie (23 dec, deploy 26, tijdelijk testaccount met 5 ingevoegde fictieve bonnen, zonder OpenAI-aanroep). M3 gedraaid; de 2 bestaande bonnen (6047 cent, btw 895) ongewijzigd. Voorstel uit historie "Koffiebar Centraal → Horeca, 3 bonnen"; twee regels gemaakt (201), dubbele "BOL.COM B.V." → 409, lege leverancier → 422; `user_id` en `active_key` niet zichtbaar. Open bonnen kregen het voorstel van hun regel; na pauzeren direct geen voorstel, na wijzigen versie 2. Auditlog: `rule_created`, `rule_decision` (koffie: versie 1, `accepted`; Bol.com: versie 2, Kantoorartikelen → Software, `changed`), `rule_paused`, `rule_resumed`, `rule_changed` (van/naar), `rule_revoked`. Meting "1 van 2 voorstellen klopten". Na intrekken: pauzeren 422, voorstel uit historie terug. Onbekende regel 404, zonder login 401. In de browser op mynumico.com: Regels-pagina met meting en voorstel, pauzeren en hervatten. Daarna verwijderd via `DELETE /api/user`: 2 gebruikers, 2 bonnen ongewijzigd, 0 regels, 0 regel-auditregels, 0 failed_jobs
- [ ] Meting loopt bij de testers (pilot)

## Fase 6 — E-mailverwerking (dag 54–60)
Staat op branch `feature/fase-6-email`. Ontvangen zit in elk Resend-abonnement (ook gratis); iedere ontvangen mail telt mee voor de maandlimiet. Uitleg: `ARCHITECTURE.md`, "Bonnen mailen"; aanzetten: `SETUP_AND_SERVICES.md` §6.

- [x] Migratie M4 (`inboxes`, `inbound_deliveries`): alleen nieuwe tabellen. `--pretend` toont alleen `create table` en indexen. Lokaal 23 dec, met back-up vooraf: bonnen, totalen en btw per gebruiker vóór en na gelijk (`3 confirmed EUR 2 9681 1617`, 3 gebruikers)
- [x] Inkomend adres per gebruiker via dezelfde intake als de upload (`App\Services\ReceiptIntake`, ook gebruikt door `POST /receipts`); niets wordt automatisch bevestigd — `InboundEmailTest::test_a_forwarded_receipt_becomes_a_receipt_through_the_same_intake_as_an_upload`, `test_with_background_reading_on_a_mailed_receipt_is_queued_like_an_upload`; bestaande upload- en bulktests groen
- [x] Webhookhandtekening (Svix, max. 5 min oud), afzender (accountadres + max. 5 toegevoegde, SPF/DKIM/DMARC), limieten (10 bijlagen, 10 MB, 50 mails per dag), bijlagecontrole op de bytes (type, scripts in pdf, versleuteling, logo's) en alleen downloads van Resend zonder API-sleutel — `test_the_webhook_trusts_only_a_valid_recent_signature`, `test_only_verified_mail_from_allowed_senders_is_processed`, `test_invalid_unsafe_or_too_many_attachments_are_refused`, `test_mails_without_or_with_too_many_attachments_and_the_daily_limit`
- [x] Tests: herhaalde bezorging (één bon, Resend één keer bevraagd; dezelfde pdf in een nieuwe mail = "stond er al"), ingetrokken of vervangen adres, ongeldige bijlagen, tijdelijke fouten opnieuw en daarna "mislukt" — `test_a_repeated_delivery_creates_nothing_twice`, `test_a_revoked_or_replaced_address_receives_nothing`, `test_a_mail_queued_before_the_address_was_revoked_is_not_processed`, `test_temporary_resend_errors_are_retried_and_then_marked_failed`
- [x] Toegang vanuit een ander account, login verplicht, account verwijderen wist adres en geschiedenis — `test_other_accounts_never_see_or_receive_each_others_mail`, `test_inbox_routes_require_a_login`, `test_deleting_the_account_removes_the_address_and_its_history`
- [x] Kaart *Bonnen mailen* op de pagina Uploaden. Browsertest 23 dec (headless Chrome, lokale stack): adres maken → `bon-…@in.numico.test`; afzender toevoegen (hoofdletters en eigen adres genormaliseerd); ondertekende webhook → 200, vervalste → 401; "Wordt verwerkt" onder *Laatst ontvangen*; nieuw adres → ander adres; uitzetten → knop "Mijn mailadres maken"
- [x] `php artisan test` 138 geslaagd (1 bekende Windows-test), `npm run lint` en `npm run build` groen, `composer audit` en `npm audit` schoon — 23 dec
- [x] Ophalen zonder webhook (gratis Resend heeft één webhookplek, bezet door Laravel Cloud): `inbound:poll` elke minuut. Bewijs: `test_without_a_webhook_the_scheduler_fetches_new_mail_once` (zelfde mail twee keer gezien → één bon; vreemd adres, mail > 72 uur en ongeldig id overgeslagen), `test_polling_does_nothing_while_it_is_off_or_resend_fails`
- [x] Resend-domein `in.mynumico.com` aangemaakt (ontvangen aan, verzenden uit, eu-west-1) — 23 dec
- [x] DNS in Vercel: MX `in` → `receive-euw1.forge.rmta.net` (10) en TXT `resend._domainkey.in` (DKIM). Resend-domein `in.mynumico.com` 23 dec op *verified* (DKIM en Receiving). Laravel Cloud: `INBOUND_EMAIL_DOMAIN=in.mynumico.com`, `INBOUND_EMAIL_POLL=true`, deploy 30
- [x] Productietest 23 dec met een echte mail (tijdelijk e2e-account, extra afzender `no-reply@mynumico.com`): pdf via Resend naar `bon-…@in.mynumico.com` → binnen ~1 minuut opgehaald door `inbound:poll` → levering `processed`, bijlage `accepted` → bon met bron `email`, status `review`, uitgelezen als Testwinkel BV, 23-12-2026, EUR 1210 cent, btw 210. Les: mail die binnenkomt terwijl het domein nog *pending* staat, bewaart Resend niet. Opgeruimd via `DELETE /api/user` → 200; daarna 2 gebruikers, 2 bevestigde EUR-bonnen 6047/895, 0 adressen, 0 leveringen, 0 failed_jobs — gelijk aan de beginstand
- [ ] **MVP opgeleverd** met handmatige eindcontrole

## Bugronde 23 dec (tussen fase 6 en 7)

Getest op productie met een tijdelijk account: alle publieke en dashboardpagina's op desktop en mobiel (390 px; geen scriptfouten, geen mislukte API-aanroepen, geen horizontale overloop), en de routes inloggen, registreren, uploaden, dubbele upload, controleren, overzicht, ZIP-export, bankimport, koppelen, regels, mailadres, account wijzigen, assistent en uitloggen. 45 API-randgevallen (rare invoer, onbekende ids, kapotte bestanden en JSON).

- [x] Onbekende pagina (`mynumico.com/bestaat-niet`) toonde de Engelse 404 van Vercel → de build maakt `dist/404.html` (kopie van de app), zodat Numico's eigen pagina verschijnt met status 404. Bewijs: `npm run build` levert `404.html`, gelijk aan `index.html`
- [x] Absurd groot id in een URL (`/api/receipts/99999999999999999999999`) gaf een 500 → route-ids maximaal 18 cijfers. Bewijs: `ErrorMessagesTest::test_unknown_or_absurd_ids_are_a_dutch_not_found`
- [x] "Niet gevonden" en een kapotte verificatielink antwoordden in het Engels met interne modelnamen → Nederlandse meldingen. Bewijs: dezelfde test en `test_a_broken_verification_link_explains_what_to_do`
- [x] Veldnamen "vendor name" en "Senders" in foutmeldingen → "leverancier" en "extra afzenders". Bewijs: `test_validation_messages_use_dutch_field_names`
- [x] Mijn account: vinkje bij "Ik begrijp…" stond los boven de tekst en de kaart *Account verwijderen* plakte tegen *Beveiliging* → vinkje naast de tekst, 20 px ruimte. KVK-veld noemt nu "8 cijfers" bij een fout
- [x] Na de merge op productie gecontroleerd (23 dec): eigen 404-pagina, Nederlandse meldingen en accountpagina op desktop en mobiel; testaccounts verwijderd en beginstand hersteld

## Fase 7 — Autopilot en praktijktesten (dag 61–90)

Fase 7a (branch `feature/fase-7a-autopilot`). Numico bevestigt nog steeds niets zelf.

- [x] Migratie M5 (`gebruikers.autopilot_paused_at`, `chat_runs`): `--pretend` toont alleen `add column`, `create table` en een index. Lokaal 25 dec, met back-up vooraf: totalen per gebruiker vóór en na gelijk (`3 confirmed EUR 2 9681 1617`, 3 gebruikers)
- [x] Voorstellen vs. beslissingen vergeleken, met schaduwcontrole op alle 7b-voorwaarden — `AutopilotTest::test_every_first_confirmation_is_compared_with_the_proposal`, `test_a_later_correction_makes_an_accepted_proposal_wrong_and_ends_the_streak`, `test_a_complete_proposal_would_have_qualified_but_nothing_is_confirmed_automatically`, `test_each_missing_condition_blocks_a_proposal`
- [x] Terugdraaien (`/undo`) met reden, exports als verouderd gemarkeerd — `test_undo_reopens_a_receipt_with_a_reason_and_marks_exports_outdated`, `test_an_accidental_confirmation_says_nothing_about_the_proposal`, `test_only_a_real_correction_of_a_confirmed_receipt_outdates_an_export`
- [x] Centrale uitschakelknop per gebruiker (pagina Regels) en voor iedereen (`AUTOPILOT_ENABLED`) — `test_the_switch_stops_every_suggestion_at_once_and_only_for_this_user`
- [x] Meting: correcties per veld, doorlooptijd, kosten per document (`autopilot:report`) — `test_the_report_applies_the_roadmap_criteria`, `test_chat_usage_is_recorded_without_its_text`. Kosten blijven "onbekend" tot de eigenaar `OPENAI_PRICE_*` invult
- [x] Waarschuwingen: taak > 10 min, 80% AI-budget (`operations:watch`) — `test_the_operator_is_warned_once_about_hanging_tasks`, `test_the_ai_budget_warning_covers_receipts_and_chat_of_this_month`
- [x] Toegang vanuit een ander account en login verplicht — `test_other_accounts_cannot_undo_or_see_anything`, `test_autopilot_routes_require_a_login`
- [x] Browsertest 25 dec (headless Chrome, lokale stack): voorstellen uit → regel "Uit" en geen koppelvoorstellen; aan → weer 8 voorstellen; bon bevestigd, export "Actueel", teruggedraaid met reden → export "Mogelijk verouderd", bon onder "Opnieuw geopend"; terugdraaischerm ook op 390 px
- [x] Backendtests 25 dec: 160 gedraaid, 159 geslaagd (1 bekende Windows-test); `npm run lint` en `npm run build` groen; `composer audit` en `npm audit` schoon
- [x] Productietest 25 dec na de merge (PR #45, deploy 37, migratie M5 uitgevoerd) met een tijdelijk e2e-account en vooraf ingevulde voorbeeldbonnen (geen AI-aanroepen): voorstellen uit → regel "Uit" en geen koppelvoorstellen, aan → weer 1 voorstel; regel vult categorie in; bevestigd, export "Actueel", teruggedraaid → export "Mogelijk verouderd" en bon onder "Opnieuw geopend"; meting 0 van 1 juist; de vier nieuwe routes geven zonder login 401. `autopilot:report` en `operations:watch` draaien, de laatste staat elke 5 minuten in de scheduler. Een echte waarschuwingsmail is niet getest (`ALERT_EMAIL` is nog leeg). Opgeruimd via `DELETE /api/user` → 200; daarna 2 gebruikers, 2 bevestigde EUR-bonnen 6047/895, overige tabellen gelijk aan de beginstand
- [x] `OPENAI_PRICE_*` (gpt-6-luna: $0,10 in, $0,50 uit per miljoen tokens), `AI_MONTHLY_BUDGET_MICROS` (€10 = $10,69 op 24 dec) en `ALERT_EMAIL` ingevuld in Laravel Cloud (deploy 39, 25 dec). Testmail verstuurd en door de eigenaar ontvangen. Kosten van web_search tellen niet mee (keuze van de eigenaar)

Mails aan de eigenaar (branch `feature/eigenaar-mails`, op verzoek van de eigenaar):

- [x] Migratie M6 (`owner_mails`): alleen een nieuwe tabel; lokaal totalen vóór en na gelijk
- [x] Weekbericht op maandag 8:00 met cijfers en advies uit vaste regels — `OwnerMailTest::test_the_weekly_report_counts_only_last_week_and_is_sent_once`, `test_an_empty_week_still_gives_a_useful_report`, `test_the_report_is_scheduled_on_monday_morning_dutch_time`
- [x] Mail na iedere verbetering, één keer per release — `test_each_release_is_mailed_once_even_after_the_cache_is_cleared`, `test_a_failed_mail_is_tried_again_and_without_an_address_nothing_is_marked_as_sent`
- [x] Directe mail bij fouten in de app, veel onleesbare bonnen, tegoed op of sleutel geweigerd — `test_unexpected_errors_are_reported_once_but_normal_refusals_are_not`, `test_many_unreadable_receipts_give_a_warning`, `test_an_empty_or_rejected_openai_account_gives_a_warning`
- [x] Backendtests 25 dec: 169 gedraaid, 168 geslaagd (1 bekende Windows-test); `composer audit` schoon; frontend niet gewijzigd
- [x] Productiecontrole 25 dec na de merge (PR #47): migratie M6 uitgevoerd; `owner:releases` verstuurde de eerste releasemail vanzelf om 15:20:08 UTC (één rij in `owner_mails`); `owner:weekly --show` geeft het rapport en staat gepland op maandag 8:00 Nederlandse tijd; `operations:watch` zonder waarschuwingen; 0 fouten, 0 failed_jobs; 2 gebruikers en 2 bevestigde EUR-bonnen 6047/895, ongewijzigd
- [ ] Eerste weekbericht ontvangen (maandag 28 dec)

Minder handwerk voor de ondernemer (branch `feature/goedkeuren-in-een-klik`, op verzoek van de eigenaar). Geen migratie.

- [x] Goedkeuren in één klik, met regelcategorie en duidelijke betaling — `QuickApprovalTest::test_one_click_confirms_the_shown_receipts_with_rule_category_and_clear_payment`, `test_receipts_with_a_point_of_attention_cannot_be_approved_this_way`, `test_anything_that_changed_after_the_list_was_shown_is_skipped`, `test_only_a_payment_without_doubt_is_linked`
- [x] Telt niet mee voor de 7b-criteria, tenzij fout — `test_list_approvals_do_not_count_towards_automatic_confirmation_unless_they_were_wrong`
- [x] Vraag om een vaste categorie na de tweede bon — `test_after_the_second_receipt_numico_asks_once_for_a_fixed_category`
- [x] Ander account, foute invoer, login — `test_other_accounts_and_bad_input_change_nothing`, `test_the_routes_require_a_login`
- [x] Browsertest 25 dec (headless Chrome, lokale stack): 8 bonnen in één klik, 1 betaling gekoppeld, vraag beantwoord met "Ja, altijd" → regel actief; lijst ook op 390 px zonder overloop
- [x] Backendtests 25 dec: 177 gedraaid, 176 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon
- [x] Productietest 25 dec na de merge (PR #49, deploy 42) met een tijdelijk e2e-account en vooraf ingevulde voorbeeldbonnen (geen AI-aanroepen): 2 bonnen in één klik goedgekeurd, 1 betaling gekoppeld, vraag beantwoord met "Ja, altijd" → regel actief; 390 px zonder overloop; route zonder login 401; releasemail vanzelf verstuurd om 15:35 UTC. Opgeruimd via `DELETE /api/user` → 200; alle tabellen gelijk aan de beginstand (2 gebruikers, 6047/895), 0 fouten
- [x] Weekmail aan de ondernemer (branch `feature/weekmail-ondernemer`): vrijdag 8:00, echte cijfers per gebruiker, één keer per week — `WeeklyMailTest::test_the_mail_holds_the_real_figures_of_this_user_only`, `test_no_mail_without_work_a_confirmed_address_or_when_switched_off`, `test_a_failed_mail_is_tried_again_and_does_not_stop_the_others`, `test_the_mail_is_scheduled_on_friday_morning_dutch_time`
- [x] Missende bonnen op de pagina Bank, weg te klikken per betaling of per naam — `test_payments_that_need_no_receipt_are_not_listed`, `test_a_payment_or_a_name_can_be_clicked_away_and_put_back`, `test_another_account_cannot_see_or_change_these_payments`
- [x] Uitzetten via de link in de mail en bij Mijn account; banktekst kan geen link in de mail zetten — `test_the_link_in_the_mail_switches_only_this_users_mail_off`, `test_bank_text_cannot_add_links_to_the_mail`
- [x] Migratie M7 (3 optionele kolommen): `--pretend` bekeken; op een kopie van de lokale testdatabase totalen per gebruiker vóór en na gelijk
- [x] Browsertest 25 dec (headless Chrome, lokale stack): mail bekeken, betaling weggeklikt en teruggezet, weekmail uit via de link en weer aan bij Mijn account; 390 px zonder afgekapte knoppen
- [x] Backendtests 25 dec: 186 gedraaid, 185 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon
- [x] Productietest 25 dec na de merge (PR #51, deploy 44) met een tijdelijk e2e-account en voorbeeldgegevens (geen AI-aanroepen): `users:weekly --user` verstuurde één mail naar het testadres van Resend en de tweede keer niets; cijfers en Nederlandse voettekst klopten; andere gebruikers kregen niets. Op mynumico.com: missende bonnen weggeklikt per naam, weekmail uit via de link en weer aan bij Mijn account, 390 px zonder afgekapte knoppen; routes zonder login 401, uitzetten met GET 405. Opgeruimd via `DELETE /api/user` → 200; 2 gebruikers en 2 bevestigde EUR-bonnen 6047/895, ongewijzigd; 0 failed_jobs; releasemail vanzelf verstuurd om 15:50 UTC; planning vrijdag 7–11 UTC
- [ ] Eerste echte weekmail verstuurd (vrijdag 1 januari 2027)
- [x] Kwartaalpakket voor de boekhouder (branch `feature/kwartaalpakket`): één ZIP met bonnen, btw-overzicht en betalingen zonder bon — `QuarterPackageTest::test_the_package_holds_the_receipts_totals_and_every_payment_without_a_receipt`, `test_the_list_shows_what_is_ready_and_missing_and_when_a_download_is_outdated`, `test_without_bank_data_the_overview_says_payments_were_not_checked`
- [x] Ander account, login en lege kwartalen — `test_other_accounts_guests_and_empty_quarters_get_nothing`
- [x] Kwartaalmail, één keer per kwartaal — `test_the_mail_is_sent_once_per_quarter_with_the_users_own_figures`, `test_the_mail_is_scheduled_shortly_after_each_quarter`
- [x] Migratie M8 (1 optionele kolom): `--pretend` bekeken; op een kopie van de lokale testdatabase totalen per gebruiker vóór en na gelijk
- [x] Browsertest 25 dec (headless Chrome, lokale stack): pakket gedownload en uitgepakt, overzicht en mail bekeken; 390 px zonder afgekapte onderdelen
- [x] Backendtests 25 dec: 192 gedraaid, 191 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon
- [x] Productietest 25 dec na de merge (PR #53) met een tijdelijk e2e-account en voorbeeldgegevens (geen AI-aanroepen): pakket van het 4e kwartaal gedownload via mynumico.com, met 3 originele bonnen, EUR en USD apart en elke betaling zonder bon met de juiste reden; `users:quarter --user` verstuurde één mail naar het testadres van Resend en de tweede keer niets; andere gebruikers kregen niets; routes zonder login 401; 390 px zonder afgekapte onderdelen. Opgeruimd via `DELETE /api/user` → 200; 2 gebruikers en 2 bevestigde EUR-bonnen 6047/895, ongewijzigd; 0 failed_jobs; releasemail vanzelf verstuurd om 16:05 UTC
- [x] Gevonden bij die test en hersteld (branch `fix/kwartaalmail-bankdatum`): de kwartaalmail vroeg om een nieuw bankbestand terwijl er al latere betalingen waren — `QuarterPackageTest::test_the_mail_does_not_ask_for_bank_data_that_is_already_there`; 193 tests gedraaid, 192 geslaagd (1 bekende Windows-test)
- [ ] Eerste echte kwartaalmail verstuurd (5 januari 2027)
- [x] Welkomstscherm met de eerste stappen (branch `feature/welkomstscherm`), ander account en login — `WelcomeTest::test_each_step_is_done_after_the_user_took_it_and_never_by_another_account`, `test_the_mail_step_is_left_out_when_mailing_is_off_and_a_login_is_required`
- [x] Weekbericht aan de eigenaar telt hoe ver accounts zijn — `OwnerMailTest::test_the_weekly_report_counts_only_last_week_and_is_sent_once`
- [x] Browsertest 25 dec (headless Chrome, verse lokale database): geregistreerd via `/register?plan=pilot`, stappen afgevinkt, verbergen blijft na herladen; 390 px zonder afgekapte onderdelen
- [x] Backendtests 25 dec: 195 gedraaid, 194 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon; geen migratie
- [x] Productietest 25 dec na de merge (PR #55) met een tijdelijk e2e-account (geen AI-aanroepen): geregistreerd via mynumico.com/register?plan=pilot, 4 stappen getoond, eigen Numico-adres gemaakt via de stap → afgevinkt, blok weg zodra alles gedaan is (bon en banktransactie als voorbeeldgegevens toegevoegd); 390 px zonder afgekapte onderdelen; route zonder login 401; `owner:weekly --show` telt de stappen. Opgeruimd via `DELETE /api/user` → 200; 2 gebruikers en 2 bevestigde EUR-bonnen 6047/895, ongewijzigd; 0 failed_jobs; releasemail vanzelf verstuurd om 16:20 UTC
- [x] Privacyverklaring gebouwd op `/privacy` (branch `feature/privacyverklaring`), met links in de footer, bij registreren en bij Mijn account; inhoud vergeleken met de code, de hostinginstellingen en de voorwaarden van de diensten
- [x] Controle 25 dec: 195 backendtests gedraaid, 194 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon; browsertest op 1280 en 390 px zonder afgekapte onderdelen; geen migratie
- [x] Privacyverklaring op productie gecontroleerd (25 dec, `/privacy` geeft 200 met de nieuwste tekst)
- [x] Bestanden van een verwijderd account worden opnieuw geprobeerd tot ze weg zijn (branch `fix/privacy-aandachtspunten`, M9) — `FileDeletionTest` (5 tests); op productie 25 dec geen achtergebleven bestanden gevonden (0 bestanden in de bucket)
- [x] Assistent stuurt minder mee naar OpenAI — `AdministrationTest::test_chat_sends_the_provider_only_what_the_question_needs`
- [x] Bewaartermijn van back-ups nagekeken bij Laravel Cloud (1 dag, 1 snapshot aanwezig; binaire logs ongeveer 8 dagen volgens de documentatie) en aangepast in de privacyverklaring
- [x] Migratie M9 (1 nieuwe tabel) bekeken met `--pretend`; bestaande tabellen blijven ongewijzigd
- [x] Controle 25 dec: 201 backendtests gedraaid, 200 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon
- [x] Na de merge (PR #57) op productie: tabel M9 en het wiscommando aanwezig, geen open verwijderingen, bonaantallen en totalen per gebruiker gelijk, nieuwe privacytekst live
- [x] AVG-controle verwerkt (branch `fix/privacy-afronding`): leeftijd, aanhef en aantal werknemers niet meer gevraagd of opgeslagen — `AuthTest::test_registration_never_stores_details_numico_does_not_need`; bestaande waarden ongewijzigd
- [x] Zoeken op internet alleen bij belastingvragen — `AdministrationTest::test_chat_sends_the_provider_only_what_the_question_needs`
- [x] Verwijderde accounts opnieuw wissen na het terugzetten van een back-up — `FileDeletionTest::test_an_account_that_returns_with_a_restored_backup_is_deleted_again`
- [x] Controle 25 dec: 202 backendtests gedraaid, 201 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon; browsertest van registratie en privacypagina op 1280 en 390 px; geen migratie
- [x] Hersteltest database 25 dec: snapshot van 02:46 UTC teruggezet in de tijdelijke cluster `numico-hersteltest` (binnen ongeveer 1 minuut beschikbaar); gebruikers, bonnen en chatberichten via hash gelijk aan productie, totalen per gebruiker gelijk; daarna 5 ontbrekende migraties op de kopie gedraaid, schema gelijk aan productie. Productie bleef onaangeroerd. Bestanden van bonnen vallen hier niet onder
- [ ] **(eigenaar)** Tijdelijke cluster `numico-hersteltest` verwijderd in Laravel Cloud
- [x] Productietest 25 dec met een tijdelijk e2e-account (geen AI-aanroepen): meegestuurde leeftijd, aanhef en aantal werknemers niet opgeslagen; nepbon met bestand in de bucket geplaatst; `DELETE /api/user` → 200 met `files_pending: false`, bestand, bon en account weg, merkteken zonder persoonsgegevens aanwezig; `accounts:reapply-deletions` meldt 0; 2 gebruikers en totalen gelijk
- [x] Back-ups van `numico_production` op 7 dagen gezet (25 dec, teruggelezen: `retention_days` 7, status available); privacyverklaring en concept-overeenkomst aangepast
- [x] Nachtelijke back-up van originele bonnen gebouwd (branch `feature/bonnen-backup`): kopie, terugzetten, wissen op beide plekken en waarschuwingen — `ReceiptBackupTest` (6 tests)
- [x] Privébucket `numico-receipts-backup` (R2, EU) aangemaakt en gekoppeld als schijf `receipts-backup` (25 dec)
- [x] `RECEIPTS_BACKUP_DISK=receipts-backup` ingevuld in Laravel Cloud (25 dec); actief vanaf de eerstvolgende deploy
- [x] Controle 25 dec: 208 backendtests gedraaid, 207 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon; geen migratie
- [x] Productietest 25 dec na de merge met een tijdelijk e2e-account (geen AI-aanroepen): nepbon gekopieerd naar de aparte bucket, tweede keer niets gekopieerd, origineel gewist en teruggezet met gelijke inhoud; na `DELETE /api/user` weg op beide plekken; 2 gebruikers en totalen gelijk; planning staat op 02:00 UTC. De 2 oude bonnen zonder origineel worden als ontbrekend geteld (al bekend sinds 23 dec)
- [ ] **(eigenaar)** Verwerkersovereenkomst met klanten: concept staat in `docs/VERWERKERSOVEREENKOMST_CONCEPT.md`; laten nakijken, daarna publiceren en laten accepteren bij registratie
- [ ] **(eigenaar)** Privacyverklaring laten nakijken door iemand met kennis van de AVG, en verwerkersovereenkomsten met OpenAI, Laravel Cloud, Resend en Vercel nagaan

Nieuwe stijl (branch `feature/nieuwe-stijl`, op verzoek van de eigenaar):

- [x] Homepage, publieke pagina's en dashboard in één lichte stijl; Three.js-achtergrond met bonnen die de scroll volgt; bedrijfsnaam uit het menu; cijfers weer direct op het overzicht in plaats van ingeklapt
- [x] Browsertest 31 dec (headless Chrome, nagebootste API): homepage op 390, 820, 1024 en 1440 px, dashboardpagina's op 1440 px en de belangrijkste op 390 px; inloggen, hulp, periodefilter, Mijn account en uitloggen werken; geen externe verzoeken of fouten op die route; homepage ook met verminderde beweging
- [x] Controle 31 dec: 213 backendtests gedraaid, 212 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon na kleine updates van vier backendpakketten; geen migratie
- [ ] Vloeiendheid van de achtergrond bekeken op een echte telefoon
- [x] Productietest 31 dec met een tijdelijk e2e-account en voorbeeldbonnen (geen AI-aanroepen): registreren, bon controleren, bankimport met koppelvoorstel, export en kwartaalpakket (200), zonder login 401, 390 px zonder overloop, account verwijderd; 2 gebruikers en totalen gelijk
- [ ] **(eigenaar)** Backend, database en cache staan sinds 31 dec uit. Weer aan? Zet dan `SIGNUPS_OPEN` in `frontend/src/components/administration/api.ts` op `true`, zodat registreren terugkomt

Vragenlijst en kleiner menu (branch `feature/vragenlijst`, op verzoek van de eigenaar):

- [x] Eén vraag tegelijk op het overzicht (bon goedkeuren, betaling koppelen, missende bon, vaste categorie), met Later en Ongedaan maken; bestaande endpoints, geen automatische bevestiging
- [x] Menu met alleen Overzicht en Bonnen; Bank als tab bij Bonnen, Regels als tab bij Mijn account, assistent verborgen in menu en op de website; oude adressen en maillinks werken nog
- [x] Browsertest 31 dec (headless Chrome, nagebootste API): alle soorten vragen, foutmelding, Later en Ongedaan maken op 1440 en 390 px zonder overloop; acht dashboardpagina's met juiste titel en gemarkeerd menu
- [x] Test 31 dec met de echte backend op een tijdelijke lokale SQLite-database (OpenAI geblokkeerd): goedkeuren met koppeling, terugdraaien, betaling kiezen, bon aanvullen, "nooit nodig" en een bon toevoegen vanuit de vraag
- [x] Controle 31 dec: 213 backendtests gedraaid, 212 geslaagd (1 bekende Windows-test); lint en build groen; audits schoon; geen migratie
- [ ] Bekeken en goedgekeurd door de eigenaar, daarna live

Fase 7b en 7c:

- [ ] Criteria gehaald (≥ 100 voorstellen, ≥ 99 juist, ≥ 10 op rij per regel) — **anders blijft de pilot in voorstelmodus**
- [ ] (P2) Automatische bevestiging voor goedgekeurde regels
- [ ] Eerste 20 automatische resultaten per gebruiker gecontroleerd
- [ ] Herstel en uitschakeling getest
- [ ] Evaluatie met de vijf testers; besluit per regel
- [ ] Tijdwinst t.o.v. nulmeting gerapporteerd
- [ ] Besluit over prijs en betaald abonnement
- [ ] Foutenoverzicht en verbeterlijst

## Vindbaarheid van de openbare website (1 januari 2027)

- De Vite-build maakt statische HTML voor de homepage, mogelijkheden, prijzen en privacy. De controle in `frontend/scripts/prerender.mjs` draait bij `npm run build` en controleert onder meer titels, koppen, canonieke adressen en de openbare routes.
- In de Vercel-preview zijn de sitemap, robots.txt en de vier openbare pagina’s opgehaald (HTTP 200). Login en dashboard bevatten `noindex`. Een onbekend adres geeft HTTP 404. De preview zelf heeft een extra noindex-header van Vercel.
- [ ] Controleer na publicatie op mynumico.com dat de vier pagina’s zonder noindex-header bereikbaar zijn. Verifieer het domein in Google Search Console, dien https://mynumico.com/sitemap.xml in en controleer de homepage met URL-inspectie.

Vervolg op 1 januari 2027, op verzoek van de eigenaar:

- [x] Drie uitlegpagina’s: `/bonnetjes-scannen-zzp`, `/bonnen-digitaal-bewaren` en `/bonnen-aanleveren-boekhouder`, met links in de voettekst en in de sitemap. De controle in `prerender.mjs` slaagt voor zeven pagina’s.
- [x] Open Graph-tags en deelafbeelding op alle openbare pagina’s, gecontroleerd in `prerender.mjs`.
- [x] Dashboard apart geladen: hoofdbundel van 117 naar 88 kB (gzip). Berekende stijlen van alle elementen op zeven dashboardpagina’s gelijk aan de vorige versie (headless Chrome, 1280 px, nagebootste API).
- [x] Maillink voor wie bericht wil als aanmelden weer kan. `SIGNUPS_OPEN` blijft `false` zolang de backend uit staat.
- [ ] **(eigenaar)** Domein verifiëren in Google Search Console en de sitemap indienen.
