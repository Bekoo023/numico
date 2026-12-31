# Architectuur

Numico is één Laravel-backend met één React-frontend. Het Autopilot-plan (V2) houdt die stack aan en voegt een **worker** en **scheduler** toe. Dit document beschrijft de huidige situatie (na fase 0) en het doel aan het einde van de 90 dagen.

## 1. Overzicht

```
                 ┌───────────────────────────┐
  Browser ──────▶│ Vercel: React/Vite (SPA)  │  mynumico.com
                 └─────────────┬─────────────┘
                               │ HTTPS + Bearer-token (Sanctum)
                               ▼  VITE_API_BASE_URL
┌──────────────────────────────────────────────────────────────────┐
│ Eén omgeving (te kiezen in week 1: Laravel Cloud of VPS + Forge) │
│                                                                  │
│  Laravel API ──▶ database (receipts, gebruikers, jobs, …)         │
│      │       ──▶ privéopslag (originele bonnen)                   │
│      │                                                           │
│      └─ dispatch ─▶ Worker (queue:work) ──▶ OpenAI Responses API  │  ← fase 1
│                     Scheduler (schedule:run) — herstel, meldingen │  ← fase 1
│  Mail ──▶ mailprovider (herstel, verificatie, later inbox)        │
└──────────────────────────────────────────────────────────────────┘
```

API, worker en scheduler **moeten** dezelfde database en dezelfde privébestanden kunnen lezen. Vercel kan geen worker of scheduler draaien; alleen de frontend staat daar.

## 2. Backend

| Onderdeel | Bestand | Rol |
|---|---|---|
| Routes | `backend/routes/api.php` | Alle endpoints onder `/api`. Publieke accountroutes hebben rate limits; de rest vereist `auth:sanctum`. |
| Accounts | `AuthController`, `ProfileController` | Registratie, login/logout, wachtwoordherstel, e-mailverificatie, profiel. |
| Bonnen | `ReceiptController` | Lijst + totalen, upload, uitlezen, bevestigen, download. `owned()` begrenst elke query tot de ingelogde gebruiker. |
| Export | `ReceiptExportController` | ZIP met `bonnetjes.csv` en originelen; alleen bevestigde bonnen. |
| Assistent | `AdministrationChatController` | Vragen over eigen gecontroleerde bonnen; fiscale vragen alleen met officiële bron. |
| AI | `Services/AdministrationAi`, `Services/AiException` | Eén plek voor alle OpenAI-aanroepen, foutclassificatie en de quota-circuit breaker. |
| Instellingen | `config/numico.php` | Frontend-URL en AI-time-outs. |

### Datamodel (nu)

- `gebruikers` — accounts. **Foreign keys verwijzen naar `gebruikers`, niet naar `users`** (de tabel `users` bestaat wel uit de Laravel-basismigratie, maar wordt niet gebruikt).
- `receipts` — één rij per bon. Bedragen in **gehele centen**. Statussen: `uploaded` → `processing` → `review` → `confirmed`, of `failed`. Uniek op `(user_id, sha256)`.
- `administration_messages` — chatgeschiedenis per gebruiker.
- `personal_access_tokens` — Sanctum, verlopen na `SANCTUM_EXPIRATION` minuten.
- `password_reset_tokens` — herstel, 60 minuten geldig.
- `jobs`, `failed_jobs`, `job_batches`, `cache` — queue en gedeelde locks.
- Sinds M1 (fase 1): `receipts.version` (stijgt bij iedere nieuwe uitleesaanvraag en iedere correctie), `receipts.claimed_until` (claim van een job), plus `source`, `batch_id`, `invoice_number`, `vendor_key`, `review_reason`, `confirmed_by_type`. Tabellen `processing_runs` (tokens en kosten per AI-poging), `audit_events` (wie wat deed, per bonversie; geen documentinhoud) en `exports` (welke bonnen in welke export zaten).
- Sinds M2 (fase 4): `bank_imports` (één rij per geüpload afschrift; de ingelezen regels staan alleen tussen voorvertoning en bevestigen in `preview_rows`), `bank_transactions` (bedrag in centen, negatief = afschrijving; uniek op `(user_id, fingerprint)`), `receipt_matches` (voorstellen en keuzes, fase 4b) en `receipts.bank_transaction_id`. Die laatste kolom is optioneel en uniek, en heeft bewust geen foreign key: op SQLite bouwt een foreign key de hele `receipts`-tabel opnieuw op.
- Sinds M3 (fase 5): `automation_rules` (regels per leverancier, alleen voorstellen).
- Sinds M4 (fase 6): `inboxes` (persoonlijk mailadres, token alleen als hash + versleutelde kopie) en `inbound_deliveries` (één rij per mail en per bijlage, uniek op inbox + mail + bijlagenummer).
- Sinds M5 (fase 7a): `gebruikers.autopilot_paused_at` (leeg = voorstellen aan) en `chat_runs` (tokens en kosten per assistentantwoord, zonder de tekst).

### Achtergrondverwerking (fase 1, schakelaar `RECEIPTS_ASYNC_EXTRACTION`)

Upload of `POST /receipts/{id}/extract` zet de bon op `processing`, verhoogt de versie en plant `ExtractReceipt(bon, versie)` in na de commit (HTTP 202). De frontend vraagt `GET /receipts/{id}` op tot de status verandert. De job:

1. **claimt** de bon alleen als versie en status nog kloppen en er geen geldige claim is (claim = `AI_REQUEST_TIME_LIMIT` + 10 s, korter dan `retry_after`);
2. roept de AI aan **zonder open transactie** en legt de poging vast in `processing_runs`;
3. schrijft het resultaat **alleen** als de versie nog dezelfde is en de status nog `processing`. Een correctie van de gebruiker tussendoor wint altijd.

Dubbele taken worden tegengehouden door de unieke sleutel (bon + versie) en daarna door de claim. Na een gecrashte worker verloopt de claim en neemt de herhaalde taak het over. `receipts:recover-extractions` (elke minuut) plant bonnen met een verlopen claim, of zonder claim na 5 minuten, opnieuw in.

### Controlelijst (fase 3)

`GET /review-items` geeft alle open bonnen van de gebruiker, behalve `processing` (alleen geteld), gegroepeerd per eerste reden. `App\Services\ReviewReasons` bepaalt de redenen bij het opvragen. Er wordt niets opgeslagen, dus bonnen, totalen en exports blijven gelijk.

Volgorde: uitlezen mislukt · nog niet uitgelezen · gegevens ontbreken · mogelijk dubbel · btw past niet bij het totaal · datum controleren · andere valuta · de AI twijfelt · klaar om te bevestigen.

| Reden | Wanneer |
|---|---|
| Mogelijk dubbel | Een andere bon van dezelfde gebruiker heeft dezelfde leverancier (zonder hoofdletters), datum, valuta en hetzelfde totaal. De andere bon mag al gecontroleerd zijn. |
| Btw past niet | Het btw-bedrag is minstens zo groot als het totaal, of het teken verschilt. Bij EUR ook: btw hoger dan 21,5% van het bedrag zonder btw. |
| Datum controleren | De datum ligt meer dan één dag in de toekomst of meer dan twee jaar terug (Nederlandse datum). |

De lijst toont maximaal 500 bonnen (`truncated`). De frontend (`/dashboard/controleren`) opent per bon het bestaande controlescherm met de redenen erbij. Bevestigen gaat via `PATCH /receipts/{id}`, zoals bij elke bon.

### Bankimport (fase 4a)

`POST /bank-imports/preview` leest een CSV-export (`App\Services\BankCsvParser`). De bank wordt herkend aan de kolomnamen, niet aan de volgorde. Ondersteund:
- Revolut, met de kopregel in het Nederlands of het Engels. Alleen regels met status voltooid/completed worden geïmporteerd; andere statussen worden geteld als overgeslagen. Kosten worden een eigen uitgaande transactie.
- ING, met komma of puntkomma, met of zonder `Saldo na mutatie`.
- Rabobank.
- ABN AMRO TXT/.TAB: geen kopregel, 8 vaste kolommen (rekening, munt, datum, beginsaldo, eindsaldo, rentedatum, bedrag, omschrijving), herkend aan de opbouw van de eerste regel en alleen op tabs gesplitst. Naam en IBAN van de tegenpartij komen uit de omschrijving (`/NAME/…/IBAN/…` of `Naam: … IBAN: …`); bij pinbetalingen blijft alleen de omschrijving.

Bestanden met nul-bytes worden geweigerd. Bedragen worden zonder kommagetallen omgezet naar centen. Bestanden in Windows-1252 worden UTF-8. Kan één regel niet gelezen worden, dan wordt het hele bestand geweigerd, met regelnummer en reden. Maximaal 5 MB en 20.000 regels.

De voorvertoning bewaart de regels in `bank_imports.preview_rows` en schrijft nog geen transacties. `POST /bank-imports/{id}/commit` voegt ze toe met `insertOrIgnore` op de unieke `(user_id, fingerprint)` en wist daarna `preview_rows`. Dezelfde of een overlappende import voegt daardoor niets dubbel toe, ook als twee imports tegelijk worden bevestigd.

Vingerafdruk:
- Rabobank: rekening + `Volgnr`.
- Revolut: start- en eindtijd tot op de seconde, product en saldo, plus het volgnummer van gelijke regels.
- ABN AMRO: begin- en eindsaldo per regel, plus het volgnummer van gelijke regels.
- ING: rekening, datum, bedrag, valuta, tegenrekening, naam, omschrijving, saldo (als dat er is) en het volgnummer van gelijke regels in het bestand. Twee gelijke koffies op één dag blijven zo twee transacties.

`bank-imports:prune-previews` (dagelijks) verwijdert voorvertoningen die na een dag nog niet zijn bevestigd. Account verwijderen wist ook alle bankgegevens.

### Koppelen (fase 4b)

`App\Services\ReceiptMatcher` maakt bij het openen van `GET /matches` voorstellen in `receipt_matches` (status `suggested`). Een bon komt in aanmerking met status `review` of `confirmed`, een totaal, datum en valuta, en nog geen betaling. Een afschrijving past bij precies hetzelfde bedrag in dezelfde valuta, van 5 dagen vóór tot 35 dagen na de bondatum (late facturen). Valuta worden nooit omgerekend. Score: 100 min 2 per dag verschil, plus 20 als een woord uit de leveranciersnaam in de banktekst staat. Een paar dat al eens is voorgesteld, afgewezen of ontkoppeld wordt niet opnieuw voorgesteld.

Alleen de gebruiker koppelt: `POST /matches/{id}/accept` zet `receipts.bank_transaction_id` binnen een transactie met `lockForUpdate`. Is de bon of de betaling al gekoppeld, dan volgt 409; de unieke index vangt gelijktijdige keuzes. `reject` wijst een voorstel af, `unlink` maakt een koppeling ongedaan (`payment_linked` / `payment_unlinked` in `audit_events`). Koppelen verandert geen bedragen, status of totalen. `GET /bank-transactions` geeft per transactie de gekoppelde bon en kent het filter `unmatched` (afschrijvingen zonder bon).

### Regels per leverancier (fase 5)

Tabel `automation_rules` (M3): `vendor_key`, `vendor_name`, `category`, `max_cents` (optioneel), `mode` = `suggest`, `version`, `enabled_at` (leeg = gepauzeerd), `revoked_at`. `App\Services\VendorRules::key()` vergelijkt leveranciers zonder hoofdletters, leestekens en rechtsvorm ("Bol.com B.V." = "bol.com"). `active_key` is gelijk aan `vendor_key` totdat de regel wordt ingetrokken en daarna leeg; de unieke index `(user_id, active_key)` staat zo één niet-ingetrokken regel per leverancier toe. Regels worden nooit verwijderd (behalve bij het verwijderen van het account), zodat oude beslissingen herleidbaar blijven.

Een actieve regel stelt alleen een categorie voor bij bonnen met status `review`; met een maximum alleen voor positieve EUR-bedragen tot dat maximum. Het voorstel wordt bij iedere aanvraag live berekend (`rule_suggestion` in `/receipts`, `/receipts/{id}` en `/review-items`), dus pauzeren of intrekken werkt direct. De bewerker vult de categorie in en zegt dat de regel dat deed; de gebruiker bevestigt. Wijzigen van categorie of maximum geeft een nieuwe versie.

Audit: `rule_created`, `rule_changed`, `rule_paused`, `rule_resumed`, `rule_revoked` (onderwerp `automation_rule`); `rule_suggested` na het uitlezen en `rule_decision` bij de eerste bevestiging (onderwerp `receipt`, met regel-id, versie, voorgestelde en gekozen categorie, `accepted`/`changed`). `GET /rules` telt daaruit per regel juist/totaal en per versie de reeks juiste voorstellen op rij, en stelt nieuwe regels voor uit leveranciers waarvan de laatste 3 gecontroleerde bonnen dezelfde categorie hadden.

### Bonnen mailen (fase 6)

Iedere gebruiker kan één actief adres `bon-<24 hex>@<INBOUND_EMAIL_DOMAIN>` hebben. Het token staat als SHA-256-hash in `inboxes.token_hash` (opzoeken) en versleuteld met `APP_KEY` (opnieuw tonen). Een nieuw adres trekt het oude direct in; `active_user_id` (uniek) bewaakt één actief adres per gebruiker.

`POST /inbound/resend` (publiek, 120/min) neemt alleen webhooks aan met een geldige Svix-handtekening van hoogstens 5 minuten oud (`App\Services\Inbound\WebhookSignature`). Onbekende, ingetrokken of vreemde adressen krijgen hetzelfde antwoord als bekende. Zonder webhookplek (gratis Resend) haalt `inbound:poll` elke minuut de lijst ontvangen mail op (`INBOUND_EMAIL_POLL=true`, mails ouder dan 72 uur overgeslagen). Webhook en ophalen gebruiken allebei `App\Services\Inbound\InboundRouter`. Per mail komt één rij in `inbound_deliveries` (unieke sleutel: een herhaalde bezorging doet niets) en een taak `ProcessInboundEmail`. Die haalt de mail en de bijlagen op bij de Resend-API en:
- weigert de mail als de afzender niet het accountadres of een toegevoegd adres is (max. 5), als SPF én DKIM niet slagen of DMARC faalt, boven de daglimiet, zonder bijlagen of met meer dan 10;
- slaat inline-afbeeldingen (logo's in de handtekening) over;
- downloadt iedere bijlage alleen van `*.resend.app`/`*.resend.com` via https, zonder de API-sleutel mee te sturen;
- bepaalt het type uit de bytes (`AttachmentCheck`): alleen pdf, jpg, png, webp; maximaal 10 MB; pdf's met JavaScript, launch-acties, ingesloten bestanden of versleuteling worden geweigerd; afbeeldingen onder 5 kB zijn logo's. Er draait geen virusscanner;
- geeft een goedgekeurde bijlage aan `ReceiptIntake`, dezelfde code als de upload (dubbelcontrole op hash, privéopslag, uitlezen). De bon krijgt `source = email` en moet zoals altijd door de gebruiker bevestigd worden.

Onderwerp, tekst en afzender van een mail worden niet opgeslagen of gelogd; alleen status, reden, bestandsnaam en bonnummer. Tijdelijke fouten van Resend (429/5xx, verbinding) worden tot 3 keer opnieuw geprobeerd; een weigering (4xx) markeert de mail als mislukt.

### Voorstellen meten en terugdraaien (fase 7a)

Numico bevestigt nog steeds niets zelf. `App\Services\Autopilot` vergelijkt bij de eerste bevestiging het AI-voorstel met wat de gebruiker opslaat en schrijft één auditgebeurtenis `proposal_decision`: namen van aangepaste velden (geen waarden), juist of niet, doorlooptijd en de **schaduwcontrole**. Die beantwoordt: had fase 7b deze bon mogen bevestigen? Nodig zijn een actieve regel met maximumbedrag, precies één passende EUR-betaling met exact het tegengestelde bedrag, hoogstens 3 dagen verschil, de leverancier in de banktekst en geen enkele controlereden. Ontbrekende voorwaarden staan in `blockers`. Een latere correctie of terugdraaien maakt het voorstel alsnog onjuist, en terug wijzigen maakt het niet weer juist; per bon telt de laatste gebeurtenis. Notities tellen niet mee.

- `POST /receipts/{id}/undo` met `reason` (`wrong_data`, `duplicate`, `not_business`, `mistake`) zet een bevestigde bon terug op `review`. De reden staat in `receipts.review_reason` tot de volgende bevestiging; zolang vult geen regel de categorie in. De koppeling met een betaling blijft staan. `mistake` telt niet als fout voorstel.
- `exports.stale_at` wordt gezet als een bon uit die export wordt teruggedraaid of gewijzigd; `GET /exports` toont de laatste 10.
- **Uitschakelen:** `PUT /autopilot {paused}` per gebruiker, `AUTOPILOT_ENABLED=false` voor iedereen. Dan geen regel- en koppelvoorstellen; uitlezen, bevestigen en bestaande koppelingen blijven werken.
- **Beheerder:** `php artisan autopilot:report [--user=id]` toont de meting naast de criteria voor 7b, zonder documentinhoud. `operations:watch` (elke 5 minuten) waarschuwt bij taken langer dan 10 minuten en bij 80% van het AI-maandbudget.

### Goedkeuren in één klik

`POST /review-items/approve` bevestigt meerdere bonnen tegelijk (max. 100), op verzoek van de gebruiker. Alleen bonnen met als enige controlereden `ready` doen mee. `GET /review-items` geeft per bon een `approval` met categorie, eventuele betaling en een `token`: een hash over alles wat in de rij staat. Bij het goedkeuren berekent `App\Services\QuickApproval` die opnieuw onder een lock; wijkt hij af, dan wordt de bon overgeslagen en gemeld. Een betaling gaat alleen mee als er precies één bij deze bon past, die bij geen andere bon past, de leverancier in de banktekst staat en er hoogstens 14 dagen tussen zit.

`App\Services\ReceiptConfirmation` is de enige plek die een bon op `confirmed` zet. Goedkeuringen uit de lijst krijgen `bulk` in de audit en tellen niet mee voor de 7b-criteria (100 voorstellen, reeks per regel), omdat ze niet naast het origineel zijn gelegd. Blijken ze fout, dan tellen ze wel.

Na het bevestigen geeft de API `rule_offers`: vanaf de tweede bon op rij met dezelfde categorie vraagt Numico of dat voortaan altijd zo moet (niet voor "Overig"). "Nee" (`POST /rules/decline-offer`, vastgelegd met een hash van de leverancier) of een ingetrokken regel betekent dat de vraag niet terugkomt.

### Weekmail aan de ondernemer en missende bonnen

`users:weekly` draait op vrijdag 8:00 Nederlandse tijd (elk uur opnieuw tot 12:00 voor wie nog geen mail kreeg). Alleen bevestigde e-mailadressen, hoogstens één mail per week (`gebruikers.weekly_mail_sent_for`) en alleen als er iets te doen is. `App\Services\WeeklySummary` telt per gebruiker: klaar om goed te keuren, vraagt aandacht, te koppelen, betalingen zonder bon en de bevestigde EUR-bonnen van dit kwartaal. De mail noemt leveranciers en bedragen, maar gaat alleen naar de gebruiker zelf; in de logs staat alleen het gebruikersnummer.

- `App\Services\MissingReceipts`: afschrijvingen van de laatste 90 dagen zonder gekoppelde of voorgestelde bon. Overboekingen naar eigen geïmporteerde rekeningen tellen niet mee. Staat Autopilot uit, dan toont Numico geen missende bonnen.
- `GET /missing-receipts` en `PUT /bank-transactions/{id}/no-receipt` met `scope`: `once` (alleen deze betaling), `always` (iedere betaling aan deze naam) of `null` (terugzetten). Opgeslagen in `bank_transactions.no_receipt`.
- Uitzetten: `PUT /weekly-mail` bij Mijn account, of zonder login via de link in de mail (`/weekmail-uit`). Die pagina doet een `POST /weekly-mail/unsubscribe` met een HMAC-token per gebruiker; mailprogramma's gebruiken dezelfde route (`List-Unsubscribe`). Een GET zet niets uit, omdat mailscanners links openen.

### Kwartaalpakket voor de boekhouder

`GET /quarters` geeft het lopende kwartaal en de vier ervoor (lege weggelaten); `GET /quarters/{jaar}/{kwartaal}/export` maakt één ZIP. `App\Services\QuarterPackage` telt en schrijft de overzichten, `App\Services\ReceiptArchive` maakt de ZIP (gedeeld met `GET /receipts/export`).

- Inhoud: de originele bonnen, `bonnetjes.csv`, `btw-overzicht.csv` (per valuta en categorie), `betalingen-zonder-bon.csv` en `overzicht.html`. Alleen bevestigde bonnen tellen mee; open bonnen en betalingen zonder bon worden genoemd, zodat de boekhouder ziet wat ontbreekt. Het pakket beoordeelt niet of btw aftrekbaar is.
- Elke download komt in `exports`. Een aangepaste of later bevestigde bon maakt het pakket verouderd.
- `users:quarter` mailt op 5 januari, april, juli en oktober om 8:00 Nederlandse tijd (opnieuw tot en met de 7e) dat het vorige kwartaal klaarstaat, één keer per kwartaal (`gebruikers.quarter_mail_sent_for`, M8). Uitzetten gaat samen met de weekmail. `App\Services\MailRun` verstuurt beide mails.

### Eerste stappen van een nieuwe gebruiker

`GET /welcome` geeft per stap of die gedaan is: bon toegevoegd, bon goedgekeurd, bankgegevens geïmporteerd, eigen Numico-adres (`null` als bonnen mailen uitstaat). `Welcome.tsx` toont ze op het overzicht tot alles gedaan is. "Verbergen" wordt per gebruiker in de browser onthouden, niet op de server. `owner:weekly` telt hoeveel accounts elke stap hebben gehaald, zonder namen.

### Mails aan de eigenaar

Alles gaat naar `ALERT_EMAIL` (leeg = uit) en bevat alleen aantallen en AI-kosten, nooit namen, bonbedragen of documenten.

- `owner:weekly`: weekbericht op maandag 8:00 Nederlandse tijd (bij een mislukte mail elk uur opnieuw tot 12:00). `App\Services\OwnerReport` telt de vorige week en geeft hoogstens drie adviezen op basis van vaste regels, zonder AI. `--show` drukt het bericht af zonder te mailen.
- `owner:releases`: elke 5 minuten; mailt nieuwe regels uit `config/releases.php` één keer zodra ze live staan.
- `operations:watch`: directe waarschuwingen. Naast vastgelopen taken en het budget: onverwachte fouten (`App\Services\AppErrors`, geteld in `bootstrap/app.php`), minstens 5 én een kwart onleesbare bonnen in 24 uur, OpenAI-tegoed op en een geweigerde sleutel.

Tabel `owner_mails` (M6) onthoudt welke week- en releaseberichten zijn verstuurd, ook als de cache leeg is.

### Bestanden van verwijderde accounts

`DELETE /user` zet in dezelfde transactie een opdracht in `file_deletions` (M9) en wist daarna de bestanden. `App\Services\FileDeletion` controleert of ze echt weg zijn, want de schijven geven bij een fout alleen `false` terug. `receipts:remove-deleted-files` probeert het elke 5 minuten opnieuw; een map blijft 15 minuten in de lijst, zodat ook een upload die nog liep wordt gewist. Een bestand waar een bon naar verwijst, wordt nooit gewist. `App\Services\AccountDeletion` laat per verwijderd account 30 dagen een leeg merkteken achter in de bestandsopslag (`deleted-accounts/{id}-{aanmaaktijd}`), buiten de database. Na het terugzetten van een back-up toont `accounts:reapply-deletions` welke verwijderde accounts terug zijn; met `--force` worden ze opnieuw gewist. `operations:watch` mailt de eigenaar als een opdracht na een uur nog openstaat.

### Back-up van originele bonnen

`receipts:backup` kopieert elke nacht om 02:00 UTC nieuwe bonbestanden naar `RECEIPTS_BACKUP_DISK`. `App\Services\ReceiptBackup` vergelijkt de inhoud met `receipts.sha256`, dus een beschadigd bestand wordt nooit gekopieerd. De back-up verwijdert zelf niets; alleen `FileDeletion` wist, en dan op beide plekken. `receipts:backup --restore` zet ontbrekende bestanden terug. `operations:watch` mailt de eigenaar als het 36 uur niet is gelukt of als er bestanden uit de gewone opslag verdwenen zijn.

### Wat de assistent naar OpenAI stuurt

De vraag, de laatste 6 berichten en totalen per valuta. Losse bonnen (maximaal 200) gaan mee, behalve bij een algemene belastingvraag. Notities gaan alleen mee als de vraag daarover lijkt te gaan. Geïmporteerde bankgegevens gaan nooit mee. Zoeken op internet staat alleen aan bij een belastingvraag en de vraag direct daarna.

De migraties voor fase 1–7a (M1–M5) staan in het plan, pagina 5, en in [`AUTOPILOT_ROADMAP.md`](AUTOPILOT_ROADMAP.md). Regels: alleen additief, eerst optionele kolommen, aanvullen in batches, dubbelen controleren vóór een unieke index.

### Statussen en wie ze zet

| Status | Betekenis | Gezet door |
|---|---|---|
| `uploaded` | Bestand bewaard, nog niet (succesvol) uitgelezen. **Ook:** wachtend na een configuratiefout (AI-tegoed op, ongeldige sleutel). | upload, AI-configuratiefout |
| `processing` | Wordt uitgelezen of wacht in de queue. | extract; upload als de schakelaar aan staat |
| `review` | Voorstel klaar; gebruiker moet controleren. | extract of `ExtractReceipt` |
| `confirmed` | Door de gebruiker bevestigd; telt mee in totalen en export. | `PATCH /receipts/{id}`; terug naar `review` met `POST /receipts/{id}/undo` |
| `failed` | Uitlezen mislukt door het document of een tijdelijke storing. Handmatig invullen of opnieuw proberen. | extract |

## 3. AI-foutafhandeling

`AdministrationAi::respond()` gooit altijd een `AiException` met een `reason`:

| reason | Tijdelijk? | Configuratie? | Gevolg voor de bon |
|---|---|---|---|
| `rate_limit`, `timeout`, `provider` | ja | nee | `failed`; opnieuw proberen mag |
| `quota` | **nee** | ja | blijft `uploaded`; **circuit breaker**: 15 min geen enkele OpenAI-aanroep (`AI_QUOTA_PAUSE_MINUTES`), één `Log::critical` |
| `auth`, `not_configured` | nee | ja | blijft `uploaded`; `Log::critical` bij `auth` |
| `invalid_output`, `file_missing` | nee | nee | `failed` |

`respond()` doet zelf **geen** retries. De job `ExtractReceipt` bepaalt het beleid: maximaal drie pogingen, na 30 s en 120 s, en alleen als `isTemporary()` waar is. Quota en sleutelproblemen stoppen direct (bon blijft `uploaded`); ongeldige uitvoer wordt `failed` zonder nieuwe poging. Mislukt de laatste poging of loopt de job vast, dan zet `failed()` de bon op `failed`, mits de versie nog klopt.

De gebruiker ziet nooit providerdetails; meldingen zijn vaste Nederlandse teksten.

## 4. Time-outs

Deze waarden horen bij elkaar. Pas ze samen aan, na een meting van de echte looptijd.

| Waarde | Instelling | Standaard | Moet zijn |
|---|---|---|---|
| OpenAI-client | `OPENAI_TIMEOUT` | 100 s | kleinste |
| PHP-limiet per verzoek / job-timeout | `AI_REQUEST_TIME_LIMIT` | 120 s | > client |
| Queue `retry_after` | `DB_QUEUE_RETRY_AFTER` | 150 s | > job-timeout, anders draait een job dubbel |
| Claim van een job op een bon | afgeleid: `AI_REQUEST_TIME_LIMIT` + 10 | 130 s | > job-timeout, < retry_after, zodat een herhaalde job de claim kan overnemen |
| Lock per bon / chat | `AI_LOCK_SECONDS` | 180 s | > retry_after |

## 5. Frontend

- `src/components/administration/api.ts` — **enige** bron voor `API_BASE` en `MIN_PASSWORD_LENGTH`, plus `useAdministrationApi()` (zet de token, vangt 401 af, vertaalt fouten).
- `src/context/AuthContext.tsx` — sessie (gebruiker + token in `localStorage`).
- Pagina's in `src/pages`, dashboardonderdelen in `src/components/administration`.
- Overzicht: `Questions.tsx` toont één vraag tegelijk. `questionQueue.ts` maakt de volgorde uit `/review-items`, `/matches` en `/missing-receipts`; elk antwoord gaat via de bestaande endpoints en telt pas na een klik van de gebruiker.
- Menu: alleen Overzicht en Bonnen (`navigation` in `pages/dashboard.tsx`). `pages` in hetzelfde bestand kent ook de pagina's zonder menu-item (Controleren, Bank, Regels, Assistent, Bon toevoegen); mails en bladwijzers verwijzen daarheen, dus die routes blijven bestaan.
- Stijl: `index.css` (kleuren, basis en publieke pagina's), `home.css` (homepage) en `dashboard.css` (werkruimte). De Three.js-achtergrond met bonnen staat in `assets/ReceiptScene.tsx` en volgt op de homepage de blokken met `data-story-step`. Het lettertype Schibsted Grotesk wordt zelf gehost. Nieuwe schermen hergebruiken bestaande klassen (`auth-card`, `auth-form`, `dash-card`, `admin-notice`, `admin-warning`).
- Vercel serveert de SPA; elke directe route moet in `vercel.json` staan.

## 6. Beveiliging

- Elke query op gebruikersdata loopt via de eigenaar (`user_id`); getest met een toegangsmatrix.
- Bestanden op de private disk, download met `nosniff` en `no-store`.
- Rate limits op login, registratie, herstel, upload, uitlezen, export en chat.
- Documenttekst, leveranciersnamen en chatgeschiedenis zijn onbetrouwbare invoer voor de AI.
- Wachtwoordherstel onthult niet of een adres bestaat en trekt alle tokens in.
- CI blokkeert getrackte `.env`-bestanden en sleutelpatronen; tests kunnen geen echte HTTP-aanroep doen.

## 7. Doelarchitectuur (dag 90)

Uit het plan, pagina 4. De verwerking van een document:

1. **Invoer** — React en (fase 6) de mailwebhook gebruiken één `IntakeService`: eigenaar, bestandstype, omvang en SHA-256 controleren, origineel privé opslaan, bon als `uploaded`.
2. **Wachtrij** — `ExtractReceipt` na de databasecommit. De worker claimt de juiste versie, zet `processing`, roept `AdministrationAi` aan, bewaart het ruwe voorstel. Geen open transactie tijdens AI.
3. **Beslissing** — `ValidateReceipt`, `SuggestMatch`, `EvaluateRule`. Ontbrekende gegevens → `review`; technische uitval na retries → `failed`.
4. **Bevestiging** — `ConfirmReceipt` voor mens én automatisering: zelfde validatie, versie- en eigenaarcontrole, één transactie.
5. **Herstel** — de scheduler zoekt achtergebleven uploads en verlopen claims; een oude taak overschrijft nooit een nieuwere correctie.
