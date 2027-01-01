import type { ReactNode } from "react";
import { Link } from "react-router-dom";
import SignupLink from "../components/SignupLink";

const BELASTINGDIENST = "https://www.belastingdienst.nl/wps/wcm/connect/bldcontentnl/belastingdienst/zakelijk/ondernemen/administratie/een_administratie_opzetten";

function Guide({ title, intro, children }: { title: string; intro: string; children: ReactNode }) {
  return <section className="section container guide-page">
    <div className="page-heading"><h1>{title}</h1><p>{intro}</p></div>
    <article className="legal-text">{children}</article>
    <div className="guide-action"><SignupLink className="button button-large" /></div>
  </section>;
}

export function ScanGuide() {
  return <Guide title="Bonnetjes scannen als zzp’er" intro="Met een foto per bon houd je je uitgaven bij en raak je geen bonnetje kwijt. Zo pak je het aan.">
    <h2>Scan een bon meteen</h2>
    <p>Kassabonnen op thermisch papier vervagen en raken zoek. Maak de foto daarom op het moment dat je betaalt, of kies één vast moment per week. Dan hoef je aan het eind van het kwartaal niets meer uit te zoeken.</p>

    <h2>Wat moet er op de foto staan?</h2>
    <ul>
      <li>De hele bon, van de naam van de winkel tot de laatste regel.</li>
      <li>De datum en het totaalbedrag.</li>
      <li>Het btw-bedrag en het btw-tarief.</li>
      <li>De achterkant, als daar informatie op staat die bij de aankoop hoort.</li>
    </ul>
    <p>Leg de bon plat neer, zorg voor genoeg licht en controleer of je de kleine letters kunt lezen. Is de bon te lang voor één scherpe foto? Scan hem dan als pdf.</p>

    <h2>Zo werkt het in Numico</h2>
    <ol>
      <li>Maak een foto of kies een bestand: JPG, PNG, WebP of pdf. Je kunt twintig bonnen tegelijk uploaden.</li>
      <li>Numico leest de leverancier, datum, bedragen en btw uit.</li>
      <li>Jij controleert de gegevens en past ze aan als er iets niet klopt. Pas na jouw controle telt de bon mee.</li>
    </ol>
    <p>Importeer je ook je bankafschrift, dan zie je bij welke betalingen nog een bon ontbreekt. Bekijk <Link to="/mogelijkheden">alle mogelijkheden</Link>.</p>

    <h2>Mag de papieren bon daarna weg?</h2>
    <p>Vaak wel, maar er zijn voorwaarden. Die staan op de pagina <Link to="/bonnen-digitaal-bewaren">bonnen digitaal bewaren</Link>.</p>
  </Guide>;
}

export function KeepGuide() {
  return <Guide title="Bonnen digitaal bewaren" intro="Je mag papieren bonnen scannen en digitaal bewaren. Hier lees je waar je op moet letten voordat je het papier weggooit.">
    <h2>Hoelang moet je bonnen bewaren?</h2>
    <p>Als ondernemer bewaar je je administratie meestal 7 jaar. Voor gegevens over onroerende zaken, zoals een bedrijfspand, is dat 10 jaar. De bewaartermijnen staan bij de <a href={BELASTINGDIENST}>Belastingdienst</a>.</p>

    <h2>Wanneer mag de papieren bon weg?</h2>
    <p>Een scan kan het papier vervangen als je aan deze voorwaarden voldoet:</p>
    <ul>
      <li>De scan is juist en volledig. Staat er belangrijke informatie op de achterkant, dan scan je die ook.</li>
      <li>De scan blijft de hele bewaartermijn beschikbaar en leesbaar.</li>
      <li>Je kunt de bon bij een controle binnen redelijke tijd terugvinden en laten zien.</li>
    </ul>
    <p>Scan liever in kleur. Dat is niet verplicht, maar zo gaat er minder informatie verloren.</p>

    <h2>Contant betaald? Bewaar het papier</h2>
    <p>Bij een betaling via je zakelijke rekening hoort een afschrijving die de aankoop ondersteunt. Bij een contante betaling ontbreekt die. Bewaar dan voor de zekerheid ook de papieren bon.</p>

    <h2>Kreeg je de factuur digitaal?</h2>
    <p>Bewaar dan het digitale bestand zelf. Een afdruk van een pdf vervangt het origineel niet.</p>

    <h2>Hoe bewaart Numico je bonnen?</h2>
    <p>Numico bewaart het bestand dat je uploadt bij de uitgelezen gegevens. Je kunt je bonnen downloaden. Doe dat altijd voordat je je account verwijdert, want daarna zijn ze weg en jij blijft verantwoordelijk voor de bewaartermijn. Lees ook <Link to="/privacy">hoe we met je gegevens omgaan</Link>.</p>
    <p>Deze pagina geeft algemene informatie. Twijfel je over jouw situatie? Vraag het je boekhouder of de Belastingdienst.</p>
  </Guide>;
}

export function AccountantGuide() {
  return <Guide title="Bonnen aanleveren bij je boekhouder" intro="Een complete map per kwartaal scheelt vragen achteraf. Dit heeft je boekhouder nodig.">
    <h2>Wat lever je aan?</h2>
    <ul>
      <li>Alle bonnen en inkoopfacturen van het kwartaal, als leesbare bestanden.</li>
      <li>Per bon de datum, de leverancier, het totaal en de btw.</li>
      <li>De bankafschriften van dezelfde periode.</li>
      <li>Een lijst met betalingen waarvan de bon ontbreekt.</li>
      <li>Een korte toelichting bij uitgaven die niet voor zich spreken.</li>
    </ul>
    <p>Vraag je boekhouder vooraf in welke vorm hij de bestanden wil hebben en wanneer.</p>

    <h2>Controleer dit voordat je alles verstuurt</h2>
    <ol>
      <li>Hoort bij elke zakelijke betaling een bon of factuur?</li>
      <li>Staat er geen bon dubbel in?</li>
      <li>Klopt het btw-bedrag met wat er op de bon staat?</li>
      <li>Zitten er geen privé-uitgaven tussen?</li>
    </ol>

    <h2>Het kwartaalpakket van Numico</h2>
    <p>Numico zet je gecontroleerde bonnen per kwartaal in één ZIP. Daarin zitten:</p>
    <ul>
      <li>de originele bestanden;</li>
      <li>een lijst met alle bonnen als CSV;</li>
      <li>een overzicht van de btw;</li>
      <li>een lijst met betalingen zonder bon, als je je bankafschrift hebt geïmporteerd.</li>
    </ul>
    <p>Je downloadt het pakket en stuurt het zelf naar je boekhouder. Numico doet geen btw-aangifte voor je. Lees ook hoe je <Link to="/bonnetjes-scannen-zzp">bonnetjes scant als zzp’er</Link>.</p>
  </Guide>;
}
