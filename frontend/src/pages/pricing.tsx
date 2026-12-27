import { Link } from "react-router-dom";
import { ArrowUpRight, Check } from "lucide-react";

const included = [
  "Bonnen uitlezen en controleren",
  "Uitgaven en btw per periode",
  "Bankafschriften importeren en betalingen koppelen",
  "Kwartaalpakket voor je boekhouder",
  "Assistent voor vragen over je bonnen",
];

export default function Pricing() {
  return <section className="section container public-subpage pricing-page">
    <header className="public-page-heading"><h1>Prijzen</h1></header>
    <article className="price-card popular pilot-card" aria-label="De Numico-pilot">
      <div className="pilot-price">
        <h2 className="price">€ 0 <span>tijdens de pilot</span></h2>
        <p>Geen betaalgegevens nodig. Je gaat na de pilot niet automatisch betalen.</p>
        <Link to="/register" className="button">Account aanmaken <ArrowUpRight size={17} aria-hidden="true" /></Link>
      </div>
      <div className="pilot-included">
        <h2>Inbegrepen</h2>
        <ul>{included.map(feature => <li key={feature}><Check size={16} aria-hidden="true" />{feature}</li>)}</ul>
        <Link to="/mogelijkheden" className="text-link">Bekijk de mogelijkheden <ArrowUpRight size={15} aria-hidden="true" /></Link>
      </div>
    </article>
    <details className="pilot-question"><summary>Wat kost Numico na de pilot?</summary><p>Er is nog geen prijs vastgesteld voor na de pilot.</p></details>
  </section>;
}
