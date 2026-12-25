import { Link } from "react-router-dom";

// Describes what the code really does. Change this page, and its date, together with any new service,
// new kind of data or different retention period.
const CONTACT = "bsdesignernl@gmail.com";
const services = [
  { name: "Laravel Cloud", use: "Onze server en database, en via Cloudflare de opslag van je originele bonnen. Alles staat in de EU.", link: "https://laravel.com/cloud/legal/privacy" },
  { name: "OpenAI", use: "Leest je bonnen uit en beantwoordt je vragen aan de assistent.", link: "https://openai.com/policies/data-processing-addendum/" },
  { name: "Resend", use: "Verstuurt onze mails en ontvangt de bonnen die je doorstuurt.", link: "https://resend.com/legal/dpa" },
  { name: "Vercel", use: "Toont de website en verwerkt daarbij technische gegevens, zoals je IP-adres. Je bonnen en bankgegevens worden hier niet bewaard.", link: "https://vercel.com/legal/dpa" },
];

export default function Privacy() {
  return <section className="section container"><div className="page-heading"><h1>Privacyverklaring</h1><p>Welke gegevens Numico bewaart, waarom, en wat jij daarover te zeggen hebt.</p></div>
    <article className="legal-text">
      <p>Laatst gewijzigd op 25 december 2026.</p>

      <h2>Wie zijn wij?</h2>
      <p>Numico is een dienst van BS Designer, KVK-nummer 97001031. Heb je een vraag over je gegevens? Mail naar <a href={`mailto:${CONTACT}`}>{CONTACT}</a>.</p>
      <p>Voor je account, de beveiliging en het beantwoorden van je vragen zijn wij verantwoordelijk. In je bonnen en bankgegevens kunnen ook gegevens van anderen staan, zoals klanten of leveranciers. Die verwerken we in jouw opdracht: jij beslist wat je in Numico zet en waarom.</p>
      <p>Staat jouw naam in de administratie van een ondernemer die Numico gebruikt? Neem dan eerst contact op met die ondernemer. Wij helpen bij de afhandeling.</p>

      <h2>Wat bewaren we en waarom?</h2>
      <ul>
        <li><strong>Je account:</strong> je naam, e-mailadres en wachtwoord. Zonder die gegevens kun je geen account maken. Je wachtwoord bewaren we zo dat niemand het kan teruglezen.</li>
        <li><strong>Je bedrijf:</strong> je bedrijfsnaam en KVK-nummer, als je die invult. Ze komen op het pakket voor je boekhouder. Je kunt ze altijd leegmaken bij Mijn account. Vroeger vroegen we ook naar je leeftijd, aanhef en aantal werknemers. Heb je die toen ingevuld en wil je ze laten wissen? Mail ons.</li>
        <li><strong>Je bonnen:</strong> het originele bestand en de gegevens die eruit zijn gelezen, zoals leverancier, datum, bedragen, btw en je notities.</li>
        <li><strong>Je bankgegevens:</strong> alleen als je een bankafschrift importeert. We bewaren de datum, het bedrag, de rekeningnummers, de naam van de tegenpartij en de omschrijving. Numico heeft geen toegang tot je bankrekening.</li>
        <li><strong>Doorgestuurde mails:</strong> we controleren de afzender en halen de bijlagen eruit. In je administratie bewaren we alleen de bon, de bestandsnaam en of het verwerken is gelukt, niet de tekst van de mail. Ook bewaren we de extra afzenders die jij toestaat.</li>
        <li><strong>Je vragen aan de assistent</strong> en de antwoorden, zodat je ze kunt teruglezen.</li>
        <li><strong>Gebruik:</strong> bijvoorbeeld wanneer een bon is goedgekeurd of aangepast en wat het uitlezen kostte. Daarmee kunnen we fouten herstellen en Numico verbeteren.</li>
        <li><strong>Technische gegevens:</strong> je IP-adres, om misbruik tegen te gaan en storingen op te lossen.</li>
      </ul>
      <p>We gebruiken je account, bedrijf en administratie om onze overeenkomst met jou uit te voeren. Voor andere dingen hebben we een gerechtvaardigd belang: misbruik voorkomen, storingen oplossen, meten of onze voorstellen kloppen en je met de week- en kwartaalmail op tijd herinneren aan wat nog openstaat. Die mails zet je uit via de link in de mail of bij Mijn account.</p>
      <p>We verkopen je gegevens niet en gebruiken ze niet voor advertenties.</p>

      <h2>Wat doet de AI?</h2>
      <p>Om een bon uit te lezen, sturen we het bestand naar OpenAI. Stel je de assistent een vraag, dan sturen we je vraag, de laatste berichten en de totalen van je gecontroleerde bonnen mee. Is het nodig voor je vraag, dan sturen we ook de losse bonnen mee: leverancier, datum, bedragen en categorie. Je notities gaan alleen mee als je vraag daarover lijkt te gaan. Bij een belastingvraag kan de assistent zoeken op belastingdienst.nl, overheid.nl en kvk.nl.</p>
      <p>Bankgegevens die je importeert, sturen we niet naar OpenAI. Wat je zelf in een bestand of vraag zet, gaat wel mee. Laat daarom persoonsgegevens weg die niet nodig zijn, zoals een burgerservicenummer.</p>
      <p>OpenAI gebruikt gegevens die via deze zakelijke koppeling binnenkomen standaard niet om zijn modellen te trainen. OpenAI kan ze tot 30 dagen bewaren om misbruik op te sporen, of langer als de wet dat eist of bij een veiligheidsprobleem.</p>
      <p>De AI kan zich vergissen. Daarom telt een bon pas mee als jij hem goedkeurt. Numico neemt geen automatische besluiten over jou.</p>

      <h2>Welke diensten gebruiken we?</h2>
      <ul>{services.map(item => <li key={item.name}><strong>{item.name}:</strong> {item.use} <a href={item.link} target="_blank" rel="noreferrer">Voorwaarden van {item.name}</a></li>)}</ul>
      <p>Dit zijn Amerikaanse bedrijven of dochters daarvan. Zij kunnen gegevens ook buiten de EU verwerken, vooral in de Verenigde Staten. In hun voorwaarden staat hoe je gegevens dan beschermd blijven, bijvoorbeeld met de standaardcontractbepalingen van de Europese Commissie. Wil je meer weten of een kopie van die afspraken? Mail ons.</p>
      <p>Verder delen we je gegevens alleen als de wet ons daartoe verplicht.</p>

      <h2>Hoelang bewaren we je gegevens?</h2>
      <ul>
        <li>Je account en administratie bewaren we tot je je account verwijdert. Wil je één bon laten wissen? Mail ons dan.</li>
        <li>Verwijder je je account, dan wissen we je gegevens en originele bonnen meteen. We bewaren daarna 30 dagen alleen je accountnummer en de datum waarop je het account maakte, zodat we het account opnieuw kunnen wissen als we een back-up moeten terugzetten. Lukt dat bij een storing niet voor alle bestanden, dan proberen we het automatisch opnieuw tot ze weg zijn.</li>
        <li>Van de database maken we elke dag een back-up, die we 7 dagen bewaren. Een technisch logboek van wijzigingen kan ongeveer 8 dagen blijven staan. Daarna zijn je gegevens ook daaruit verdwenen.</li>
        <li>Van je originele bonnen maken we elke nacht een kopie in een tweede afgesloten opslag in de EU. Verwijder je je account, dan wissen we die kopie ook.</li>
        <li>Een bankafschrift dat je wel bekijkt maar niet importeert, wissen we binnen twee dagen.</li>
        <li>Mails die wij versturen of ontvangen, blijven ongeveer 30 dagen bij Resend staan.</li>
        <li>Mail je ons een vraag, dan bewaren we die mail zolang dat nodig is om je te helpen, en daarna hoogstens een jaar.</li>
        <li>Technische logboeken bewaren we alleen zolang ze nodig zijn om storingen en misbruik te onderzoeken.</li>
      </ul>
      <p>Als ondernemer moet je je administratie meestal 7 jaar bewaren. Download daarom je bonnen voordat je je account verwijdert.</p>

      <h2>Hoe beveiligen we je gegevens?</h2>
      <p>De verbinding is versleuteld en je bonnen staan in een afgesloten opslag. Andere gebruikers kunnen niet bij je administratie. De beheerder van Numico kijkt alleen in je gegevens als dat nodig is om een probleem op te lossen.</p>

      <h2>Cookies</h2>
      <p>Numico plaatst geen cookies om je te volgen. Je browser onthoudt alleen wat nodig is om ingelogd te blijven en waar je gebleven was.</p>

      <h2>Jouw rechten</h2>
      <p>Je mag je gegevens inzien, verbeteren, meenemen en laten verwijderen. Je mag ook bezwaar maken, ons vragen het gebruik te beperken, of gegevens die je vrijwillig invulde weer laten wissen. Veel kun je zelf: je past je gegevens aan of verwijdert je account bij <Link to="/dashboard/account">Mijn account</Link>, en je downloadt je bonnen bij <Link to="/dashboard/bonnetjes">Bonnetjes</Link>.</p>
      <p>Voor al het andere mail je naar <a href={`mailto:${CONTACT}`}>{CONTACT}</a>. Je krijgt binnen een maand antwoord. Hebben we meer tijd nodig, dan laten we dat binnen die maand weten. Ben je niet tevreden, dan kun je een klacht indienen bij de <a href="https://www.autoriteitpersoonsgegevens.nl/een-tip-of-klacht-indienen-bij-de-ap" target="_blank" rel="noreferrer">Autoriteit Persoonsgegevens</a>.</p>

      <h2>Wijzigingen</h2>
      <p>Verandert er iets, dan passen we deze pagina aan. Bij belangrijke wijzigingen sturen we je een mail.</p>
    </article>
  </section>;
}
