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
- [ ] Account en alle data laten verwijderen door de gebruiker (privacy-eis uit het plan; vóór de eerste pilotgebruiker)

### Eigenaar
- [x] **(eigenaar)** Hosting voor de API gekozen — `https://api.mynumico.com` draait achter Cloudflare (23 dec). Welke host en of worker, scheduler en privéopslag daar al draaien: nog vastleggen in `SETUP_AND_SERVICES.md`
- [x] **(eigenaar)** Backend deployen; `VITE_API_BASE_URL` in Vercel, `CORS_ALLOWED_ORIGINS` + `FRONTEND_URL` in de backend — bewijs 23 dec: productiebundle van mynumico.com bevat `https://api.mynumico.com`; `GET /up` → 200; `GET /api/user` zonder token → 401 JSON; eigenaar heeft via mynumico.com een nieuw account aangemaakt, is ingelogd, heeft de AI-assistent gebruikt en een bon geüpload
- [ ] **(eigenaar)** Database, opslag, worker en scheduler controleren in die omgeving (worker en scheduler zijn nodig vanaf fase 1)
- [ ] **(eigenaar)** Back-up maken én herstel testen
- [ ] **(eigenaar)** Maandbudget met melding bij 80% in OpenAI — tegoed is aangevuld (de assistent antwoordt live, 23 dec); budgetmelding nog niet bevestigd
- [ ] Eén echte bon live uitlezen (ook het model `gpt-6-luna` controleren) — bon is geüpload op 23 dec; nog bevestigen dat het uitlezen zelf slaagde
- [ ] **(eigenaar)** Mailprovider met geverifieerd afzenderdomein; één echte herstelmail en verificatiemail ontvangen
- [ ] **(eigenaar)** Privacyverklaring (OpenAI als subverwerker, opslaglocatie, bewaartermijn) publiceren
- [ ] **(eigenaar)** Korte schriftelijke pilotafspraak
- [ ] **(eigenaar)** Vijf pilotgebruikers geworven; bank en exportformaat per tester bekend
- [x] PR `feature/autopilot-foundation` gereviewd en gemerged — PR #3 (`be41214`)

## Fase 1 — Achtergrondverwerking en queues (dag 8–14)
- [ ] Migratie M1 (receipts-kolommen, `processing_runs`, `audit_events`, `exports`) — additief, aantallen en totalen per gebruiker vergeleken
- [ ] `ExtractReceipt`-job, gedispatcht na commit, claimt versie
- [ ] Retry: max. 3, oplopende wachttijd, alleen bij tijdelijke fouten; quota stopt direct
- [ ] Tokens en kosten per AI-aanroep in `processing_runs`
- [ ] Extract-route → HTTP 202, achter feature-schakelaar
- [ ] Scheduler herstelt achtergebleven uploads en verlopen claims
- [ ] Test met echte worker: dubbele taak + herstart = één resultaat
- [ ] Oude taak overschrijft nooit een nieuwere correctie
- [ ] API en worker lezen dezelfde privébestanden, ook na herstart

## Fase 2 — Bulk upload (dag 15–21)
- [ ] Meerdere bestanden kiezen/slepen (max. 20), max. 3 gelijktijdige uploads
- [ ] Voortgang per bestand, opnieuw proberen per bestand
- [ ] Voortgang overleeft herladen
- [ ] Test: 20 bestanden met één duplicaat en één onleesbare bon

## Fase 3 — Slimme controlelijst (dag 22–30)
- [ ] `GET /review-items`, gegroepeerd per reden
- [ ] Per item: bronbestand, foutreden, correctie, handmatige bevestiging
- [ ] **Nulmeting** bij iedere tester (actieve minuten per 20 documenten) — vóór dag 30
- [ ] Bestaande bonnen, totalen en exports ongewijzigd
- [ ] Interne versie opgeleverd

## Fase 4 — Bankimport en matching (dag 31–46)
- [ ] Migratie M2 (`bank_imports`, `bank_transactions`, `receipt_matches`, `receipts.bank_transaction_id`)
- [ ] Import gekozen formaat (CAMT.053 of bank-CSV): schemacontrole, voorvertoning, centen, overlap
- [ ] Dezelfde import tweemaal = geen dubbele transacties
- [ ] Eén-op-één-koppeling; accept/reject
- [ ] Lijst met betalingen zonder bon
- [ ] Tests: gelijke bedragen, datumverschillen, vreemde valuta, gelijktijdige keuzes
- [ ] Pilot gestart met voorstellen; testers importeren 6–12 maanden historie

## Fase 5 — Zelflerende regels (dag 47–53)
- [ ] Migratie M3 (`automation_rules`), één actieve regel per leverancier
- [ ] Regels aanmaken, pauzeren, intrekken
- [ ] Regelversie vastgelegd bij ieder voorstel
- [ ] Meting gestart zonder automatische bevestiging

## Fase 6 — E-mailverwerking (dag 54–60)
- [ ] Migratie M4 (`inboxes`, `inbound_deliveries`)
- [ ] Inkomend adres per gebruiker via dezelfde `IntakeService`
- [ ] Webhookhandtekening, afzender, limieten, bijlagescan
- [ ] Tests: herhaalde bezorging, ingetrokken adres, ongeldige bijlagen
- [ ] **MVP opgeleverd** met handmatige eindcontrole

## Fase 7 — Autopilot en praktijktesten (dag 61–90)
- [ ] Voorstellen vs. beslissingen vergeleken
- [ ] Terugdraaien (`/undo`), exports als verouderd markeren
- [ ] Centrale uitschakelknop
- [ ] Meting: correcties, doorlooptijd, kosten per document
- [ ] Waarschuwingen: taak > 10 min, 80% AI-budget
- [ ] Criteria gehaald (≥ 100 voorstellen, ≥ 99 juist, ≥ 10 op rij per regel) — **anders blijft de pilot in voorstelmodus**
- [ ] (P2) Automatische bevestiging voor goedgekeurde regels
- [ ] Eerste 20 automatische resultaten per gebruiker gecontroleerd
- [ ] Herstel en uitschakeling getest
- [ ] Evaluatie met de vijf testers; besluit per regel
- [ ] Tijdwinst t.o.v. nulmeting gerapporteerd
- [ ] Besluit over prijs en betaald abonnement
- [ ] Foutenoverzicht en verbeterlijst
