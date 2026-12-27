import { Link } from "react-router-dom";
import { ArrowUpRight, Check } from "lucide-react";

const available = [
  "Foto’s en pdf’s van je bonnen uitlezen",
  "Bonnen zelf controleren en corrigeren",
  "Uitgaven en btw per periode bekijken",
  "Bankafschriften importeren en betalingen koppelen",
  "Kwartaalpakket voor je boekhouder downloaden",
  "Vragen stellen over je bonnen",
];

export default function Pricing() {
  return <section className="section container">
    <div className="page-heading pricing-heading"><h1>Prijzen</h1></div>
    <div className="pricing-grid pricing-single">
      <article className="price-card popular">
        <h2 className="price">€ 0 <span>tijdens de pilot</span></h2>
        <p>Er is geen betaald abonnement. Na de pilot betaal je niet automatisch.</p>
        <ul>{available.map(feature => <li key={feature}><Check size={16} aria-hidden="true" />{feature}</li>)}</ul>
        <Link to="/register?plan=pilot" className="button">Account aanmaken <ArrowUpRight size={17} aria-hidden="true" /></Link>
      </article>
    </div>
    <div className="faq">
      <h2>Veelgestelde vragen</h2>
      <details><summary>Welke bankafschriften kan ik importeren?</summary><p>CSV van Revolut, ING of Rabobank. Voor ABN AMRO gebruik je TXT (.TAB). Numico maakt geen directe verbinding met je bank.</p></details>
      <details><summary>Kan ik mijn bonnen exporteren?</summary><p>Je downloadt gecontroleerde bonnen als CSV met de originele bestanden. Numico koppelt niet rechtstreeks met je boekhoudpakket.</p></details>
      <details><summary>Werkt Numico op mijn telefoon?</summary><p>Ja. Je kunt op je telefoon een foto maken van je bon en de bedragen controleren.</p></details>
    </div>
  </section>;
}
