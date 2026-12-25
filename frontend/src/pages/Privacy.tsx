import { Link } from "react-router-dom";

// Describes what the code really does. Change this page, and its date, together with any new service,
// new kind of data or different retention period.
const CONTACT = "bsdesignernl@gmail.com";
const services = [
  { name: "Laravel Cloud", use: "Onze server en database, en via Cloudflare de opslag van je originele bonnen. Alles staat in de EU.", link: "https://laravel.com/legal/privacy" },
  { name: "OpenAI", use: "Leest je bonnen uit en beantwoordt je vragen aan de assistent.", link: "https://openai.com/policies/data-processing-addendum/" },
  { name: "Resend", use: "Verstuurt onze mails en ontvangt de bonnen die je doorstuurt.", link: "https://resend.com/legal/dpa" },
  { name: "Vercel", use: "Toont de website. Je bonnen en bankgegevens worden hier niet bewaard.", link: "https://vercel.com/legal/dpa" },
];

export default function Privacy() {
  return <section className="section container"><div className="page-heading"><h1>Privacyverklaring</h1><p>Welke gegevens Numico bewaart, waarom, en wat jij daarover te zeggen hebt.</p></div>
    <article className="legal-text">
      <p>Laatst gewijzigd op 25 december 2026.</p>

      <h2>Wie zijn wij?</h2>
      <p>Numico is een dienst van BS Designer, KVK-nummer 97001031. Heb je een vraag over je gegevens? Mail naar <a href={`mailto:${CONTACT}`}>{CONTACT}</a>.</p>
      <p>Voor je accountgegevens zijn wij verantwoordelijk. In je bonnen en bankgegevens kunnen ook gegevens van anderen staan, zoals klanten of leveranciers. Die verwerken we voor jou: jij beslist wat je in Numico zet.</p>

      <h2>Wat bewaren we en waarom?</h2>
      <ul>
        <li><strong>Je account:</strong> je naam, e-mailadres en versleutelde wachtwoord. Die zijn nodig om je te laten inloggen. Je leeftijd, aanhef en bedrijfsgegevens vul je alleen in als je dat wilt.</li>
        <li><strong>Je bonnen:</strong> het originele bestand en de gegevens die eruit zijn gelezen, zoals leverancier, datum, bedragen, btw en je notities.</li>
        <li><strong>Je bankgegevens:</strong> alleen als je een bankafschrift importeert. We bewaren de datum, het bedrag, de rekeningnummers, de naam van de tegenpartij en de omschrijving. Numico heeft geen toegang tot je bankrekening.</li>
        <li><strong>Doorgestuurde mails:</strong> we halen de bijlagen eruit. In je administratie bewaren we alleen de bon, de bestandsnaam en of het verwerken is gelukt, niet de tekst van de mail.</li>
        <li><strong>Je vragen aan de assistent</strong> en de antwoorden, zodat je ze kunt teruglezen.</li>
        <li><strong>Gebruik:</strong> bijvoorbeeld wanneer een bon is goedgekeurd of aangepast en wat het uitlezen kostte. Daarmee kunnen we fouten herstellen en Numico verbeteren.</li>
        <li><strong>Technische gegevens:</strong> je IP-adres, om misbruik tegen te gaan en storingen op te lossen.</li>
      </ul>
      <p>We gebruiken je account en administratie om de dienst te leveren die je met ons afspreekt. Beveiliging, verbetering en de week- en kwartaalmail doen we omdat we daar een gerechtvaardigd belang bij hebben. Die mails zet je uit via de link in de mail of bij Mijn account. Gegevens die je vrijwillig invult, gebruiken we met jouw toestemming.</p>
      <p>We verkopen je gegevens niet en gebruiken ze niet voor advertenties.</p>

      <h2>Wat doet de AI?</h2>
      <p>Om een bon uit te lezen, sturen we het bestand naar OpenAI. Stel je de assistent een vraag, dan sturen we je vraag, de laatste berichten en de totalen van je gecontroleerde bonnen mee. Is het nodig voor je vraag, dan sturen we ook de losse bonnen mee: leverancier, datum, bedragen en categorie. Je notities gaan alleen mee als je vraag daarover lijkt te gaan. Geïmporteerde bankgegevens sturen we niet naar OpenAI.</p>
      <p>OpenAI gebruikt gegevens die via deze zakelijke koppeling binnenkomen standaard niet om zijn modellen te trainen. OpenAI kan ze tot 30 dagen bewaren om misbruik op te sporen, of langer als de wet dat eist.</p>
      <p>De AI kan zich vergissen. Daarom telt een bon pas mee als jij hem goedkeurt. Numico neemt geen automatische besluiten over jou.</p>

      <h2>Welke diensten gebruiken we?</h2>
      <ul>{services.map(item => <li key={item.name}><strong>{item.name}:</strong> {item.use} <a href={item.link} target="_blank" rel="noreferrer">Voorwaarden van {item.name}</a></li>)}</ul>
      <p>Dit zijn Amerikaanse bedrijven. Gegevens die OpenAI, Resend en Vercel verwerken, kunnen ook buiten de EU terechtkomen, vooral in de Verenigde Staten. Hoe zij je gegevens daar beschermen, staat in hun voorwaarden.</p>
      <p>Verder delen we je gegevens alleen als de wet ons daartoe verplicht.</p>

      <h2>Hoelang bewaren we je gegevens?</h2>
      <ul>
        <li>Je account en administratie bewaren we tot je je account verwijdert. Wil je één bon laten wissen? Mail ons dan.</li>
        <li>Verwijder je je account, dan wissen we je gegevens en originele bonnen meteen. Lukt dat bij een storing niet voor alle bestanden, dan proberen we het automatisch opnieuw tot ze weg zijn.</li>
        <li>Van de database maken we elke dag een back-up, die we 1 dag bewaren. Een technisch logboek van wijzigingen kan ongeveer 8 dagen blijven staan. Daarna zijn je gegevens ook daaruit verdwenen.</li>
        <li>Een bankafschrift dat je wel bekijkt maar niet importeert, wissen we binnen twee dagen.</li>
        <li>Mails die wij versturen of ontvangen, blijven ongeveer 30 dagen bij Resend staan.</li>
      </ul>
      <p>Als ondernemer moet je je administratie meestal 7 jaar bewaren. Download daarom je bonnen voordat je je account verwijdert.</p>

      <h2>Hoe beveiligen we je gegevens?</h2>
      <p>De verbinding is versleuteld en je bonnen staan in een afgesloten opslag. Andere gebruikers kunnen niet bij je administratie. De beheerder van Numico kijkt alleen in je gegevens als dat nodig is om een probleem op te lossen.</p>

      <h2>Cookies</h2>
      <p>Numico plaatst geen cookies om je te volgen. Je browser onthoudt alleen wat nodig is om ingelogd te blijven en waar je gebleven was.</p>

      <h2>Jouw rechten</h2>
      <p>Je mag je gegevens inzien, verbeteren, meenemen en laten verwijderen. Je mag ook bezwaar maken, ons vragen het gebruik te beperken, of je toestemming intrekken. Veel kun je zelf: je past je gegevens aan of verwijdert je account bij <Link to="/dashboard/account">Mijn account</Link>, en je downloadt je bonnen bij <Link to="/dashboard/bonnetjes">Bonnetjes</Link>.</p>
      <p>Voor al het andere mail je naar <a href={`mailto:${CONTACT}`}>{CONTACT}</a>. Je krijgt binnen een maand antwoord. Ben je niet tevreden, dan kun je een klacht indienen bij de <a href="https://www.autoriteitpersoonsgegevens.nl/een-tip-of-klacht-indienen-bij-de-ap" target="_blank" rel="noreferrer">Autoriteit Persoonsgegevens</a>.</p>

      <h2>Wijzigingen</h2>
      <p>Verandert er iets, dan passen we deze pagina aan. Bij belangrijke wijzigingen sturen we je een mail.</p>
    </article>
  </section>;
}
