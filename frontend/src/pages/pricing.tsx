import { Link } from "react-router-dom";
import { ArrowUpRight, Check, Clock } from "lucide-react";

// Only list what the product does today. Everything else goes under "in ontwikkeling", without a buy button.
// Pricing is decided at the end of the pilot (see docs/AUTOPILOT_ROADMAP.md, day 84–90).
const available = [
  "Eén of meerdere bonnen uploaden als foto of PDF",
  "Leverancier, datum, bedragen en btw automatisch uitlezen",
  "Zelf controleren en corrigeren voordat een bon meetelt",
  "Uitgaven en btw per periode, valuta's apart",
  "Bonnen en facturen doorsturen vanuit je mail",
  "Bankafschriften importeren en zien van welke betalingen de bon mist",
  "Kwartaalpakket voor je boekhouder: alle bonnen en de btw in één bestand",
  "Assistent voor vragen over je eigen bonnen",
];

export default function Pricing() {
  return <section className="section container"><div className="page-heading"><span className="eyebrow">NUMICO PILOT</span><h1>Probeer Numico <em>gratis.</em></h1><p>Maak een account aan en probeer het met je eerste bon.</p></div>
    <div className="pricing-grid pricing-grid-two">
      <article className="price-card popular"><span className="price-badge">NU BESCHIKBAAR</span><h2>Pilot</h2><p>Voor zzp'ers die hun bonnen en uitgaven op één plek willen bijhouden.</p><div className="price">€ 0<span> tijdens de pilot</span></div><ul>{available.map(feature => <li key={feature}><Check size={16} />{feature}</li>)}</ul><Link to="/register?plan=pilot" className="button">Account aanmaken <ArrowUpRight size={17} /></Link></article>
      <article className="price-card"><span className="price-badge">IN ONTWIKKELING</span><h2>Autopilot</h2><p>Nu controleer je zelf elke bon. Met Autopilot willen we je later alleen de uitzonderingen laten zien.</p><ul><li><Clock size={16} />Nog niet beschikbaar</li></ul></article>
    </div>
    <p className="pricing-note">Er is nog geen betaald abonnement: registreren is gratis en verplicht je tot niets. Over prijzen beslissen we na de pilot.</p>
    <div className="faq"><h2>Goed om te weten.</h2><details><summary>Wat kost Numico?</summary><p>Tijdens de pilot niets. Er is nog geen betaald abonnement en je account wordt nooit vanzelf een betaald abonnement. Over prijzen beslissen we na de pilot.</p></details><details><summary>Hoe begin ik met Numico?</summary><p>Maak een account aan en voeg eventueel je bedrijfsgegevens toe. Daarna kom je in je eigen werkruimte, waar je bonnetjes kunt uploaden en je administratie kunt bekijken.</p></details><details><summary>Kan ik mijn gegevens controleren?</summary><p>Ja. Bekijk de herkende gegevens van ieder bonnetje en pas ze aan waar nodig voordat je ze bevestigt. Alleen gecontroleerde bonnen tellen mee in je totalen en export.</p></details><details><summary>Hoe voeg ik mijn bankafschrift toe?</summary><p>Upload een CSV van Revolut, ING of Rabobank, of een TXT-bestand (.TAB) van ABN AMRO. Je koppelt betalingen zelf aan bonnen. Numico maakt geen directe verbinding met je bank.</p></details><details><summary>Koppelt Numico met mijn boekhoudpakket?</summary><p>Nog niet. Je kunt je gecontroleerde bonnen wel exporteren als CSV met de originele bestanden, en die zelf importeren of aan je boekhouder geven.</p></details><details><summary>Kan ik Numico op mijn telefoon gebruiken?</summary><p>Ja, je werkruimte past zich aan je scherm aan. Je kunt de website gebruiken op je telefoon, tablet en computer.</p></details></div>
  </section>;
}
