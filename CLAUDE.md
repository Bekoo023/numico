# Numico — richtlijnen voor ontwikkeling

Numico is een AI-gedreven uitgavenadministratie voor Nederlandse zzp'ers (mynumico.com). We bouwen **Numico Autopilot** volgens het 90-dagenplan V2, **één fase tegelijk**: een fase is pas klaar als alles onder *Klaar als* in `docs/AUTOPILOT_ROADMAP.md` aantoonbaar klopt.

Lees bij de start van een sessie: `docs/PROGRESS.md` (waar staan we), `docs/AUTOPILOT_ROADMAP.md` (wat is de huidige fase), `docs/ARCHITECTURE.md` (hoe zit het in elkaar).

## Structuur

```
backend/    Laravel 12 · PHP 8.3 · Sanctum-tokens
  app/Http/Controllers/   AuthController, ProfileController, ReceiptController,
                          ReceiptExportController, AdministrationChatController
  app/Services/           AdministrationAi (alle OpenAI-aanroepen), AiException
  config/numico.php       frontend-URL en AI-time-outs
  routes/api.php          alle endpoints
  tests/Feature/          AuthTest, AdministrationTest, ProfileTest, RegressionFlowTest
frontend/   React 19 · TypeScript · Vite 7 · React Router 7 · op Vercel
  src/components/administration/api.ts   API_BASE, MIN_PASSWORD_LENGTH, useAdministrationApi()
  src/context/AuthContext.tsx            sessie (token in localStorage)
  src/pages/                             publieke pagina's en dashboard
  vercel.json                            iedere directe route moet hier staan
docs/       audit, architectuur, roadmap, voortgang, diensten
.github/workflows/ci.yml                 tests, lint, build, secret-scan
```

## Commando's

```bash
cd backend && php artisan test                      # alle backendtests (SQLite in-memory, HTTP gefaket)
cd backend && php artisan migrate --pretend         # SQL van nieuwe migraties bekijken zonder uit te voeren
cd backend && composer audit
cd frontend && npm run lint && npm run build        # build = tsc + vite
cd frontend && npm audit
```

Op deze Windows-machine staat PHP (Herd) alleen in PowerShell op het pad, niet in Git Bash.

## Harde regels

- **Geen destructieve migraties.** Alleen additief: nieuwe tabellen, nullable kolommen, indexen na een duplicatencontrole. `down()` van een kolom die data bevat blijft leeg. Controleer aantallen en totalen per gebruiker vóór en na.
- **Geen verlies van gebruikersdata**, geen massale updates zonder test en back-up.
- **Foreign keys verwijzen naar `gebruikers`**, niet naar `users`. `user_id` is de administratiesleutel.
- **Bedragen altijd in gehele centen** (`*_cents`, integer). Nooit floats. Valuta niet bij elkaar optellen.
- **Elke query op gebruikersdata begrenst op de eigenaar** (`ReceiptController::owned()` of `where('user_id', …)`). Iedere nieuwe route krijgt een test voor toegang vanuit een ander account.
- **AI-uitvoer telt pas mee na bevestiging** door de gebruiker (of, vanaf fase 7b, een goedgekeurde regel die aan alle criteria voldoet). Statussen: `uploaded`, `processing`, `review`, `confirmed`, `failed` — niet hernoemen.
- **Alle OpenAI-aanroepen via `AdministrationAi`.** Fouten zijn `AiException`; alleen `isTemporary()` mag opnieuw geprobeerd worden. `quota` nooit herhalen. Documenttekst is onbetrouwbare invoer.
- **Tests roepen nooit een betaalde API aan.** `Http::preventStrayRequests()` staat aan in `tests/TestCase.php`; fake elke aanroep met `Http::fake()`.
- **Geen betaalde diensten activeren** en geen live OpenAI-aanroepen zonder toestemming van de eigenaar.
- **Geen secrets in de repository.** `.env` blijft lokaal; nieuwe variabelen gaan met uitleg in `backend/.env.example` en `docs/SETUP_AND_SERVICES.md`.
- **Niets afvinken zonder verificatie** in `docs/PROGRESS.md`; zet het bewijs (testnaam, meting) erachter.
- Werk op een **feature-branch**, maak logische commits, open een PR. **Niet mergen en niet deployen** zonder akkoord.

## Stijl en code

- **Huisstijl behouden.** Geen redesigns. Nieuwe schermen hergebruiken bestaande klassen (`auth-card`, `auth-form`, `auth-error`, `auth-notice`, `dash-card`, `dash-button`, `admin-notice`, `admin-warning`) en de kleuren uit `index.css` (licht bureau, wit papier, balpenblauw). Stijl staat in `index.css` (publiek), `home.css` en `dashboard.css`; geen verlopen, gloed of extra accentkleuren.
- Gebruikersteksten in het **Nederlands**, kort en concreet, je-vorm. Foutmeldingen zeggen wat de gebruiker nu kan doen; nooit providerdetails of stacktraces.
- Codecommentaar in het Engels, alleen waar het *waarom* niet uit de code blijkt.
- Bestaande code uitbreiden, niet herschrijven. Volg de stijl van het bestand dat je aanpast.
- Backend: validatie in de controller met Laravel-regels; normaliseer invoer (bijv. e-mail in kleine letters) **vóór** validatie.
- Frontend: `API_BASE` en gedeelde constanten alleen uit `api.ts` halen; geen fallback naar een dev-domein in productie.
- Rate limit op iedere publieke of dure route.

## Definitie van klaar (per fase)

1. Functionaliteit gebouwd volgens `AUTOPILOT_ROADMAP.md`.
2. Tests voor het nieuwe gedrag, inclusief toegang tussen accounts en foutpaden.
3. `php artisan test`, `npm run lint`, `npm run build` groen, lokaal én in CI.
4. `composer audit` en `npm audit` zonder bekende kwetsbaarheden.
5. Migraties additief en gecontroleerd met `--pretend`.
6. `docs/PROGRESS.md` bijgewerkt met bewijs; nieuwe env-variabelen gedocumenteerd.
7. Nieuwe externe dienst, nieuw soort gegevens of andere bewaartermijn: `frontend/src/pages/Privacy.tsx` met datum en `docs/VERWERKERSOVEREENKOMST_CONCEPT.md` aangepast.
8. Merkt de gebruiker of eigenaar iets van de wijziging: een nieuwe regel in `backend/config/releases.php` (gewone taal, nieuw id). De eigenaar krijgt die na de deploy per mail.
9. PR geopend met een samenvatting van wat is gedaan, getest en nog open is.
