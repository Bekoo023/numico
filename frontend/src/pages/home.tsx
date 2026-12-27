import { Link, Navigate, useLocation } from "react-router-dom";
import { ArrowRight, ArrowUpRight, ScanLine } from "lucide-react";
import ProductPreview from "../components/ProductPreview";

export default function Home() {
  const { hash, search } = useLocation();
  if (hash === "#how-it-works" || hash === "#features") {
    return <Navigate to={{ pathname: "/mogelijkheden", search }} replace />;
  }

  return <>
    <section className="hero container">
      <div className="hero-copy">
        <h1>Je bonnen en uitgaven<br /><em>bij elkaar</em></h1>
        <p>Maak een foto van je bon. Numico leest hem uit, jij controleert de bedragen.</p>
        <div className="hero-actions">
          <Link to="/register" className="button">Account aanmaken <ArrowUpRight size={18} aria-hidden="true" /></Link>
        </div>
      </div>
      <ProductPreview />
    </section>

    <section className="container receipt-story" aria-labelledby="receipt-story-title">
      <div className="receipt-story-heading">
        <h2 id="receipt-story-title">Van bon naar <em>boeking</em></h2>
        <Link to="/mogelijkheden" className="text-link">Bekijk de mogelijkheden <ArrowRight size={17} aria-hidden="true" /></Link>
      </div>

      <figure className="receipt-story-figure">
        <div className="receipt-story-stage">
          <div className="story-paper" aria-hidden="true">
            <ScanLine size={21} />
            <strong>Studio Papier</strong>
            <span className="story-paper-date">12 december</span>
            <div className="story-paper-line"><span>Kantoorpapier</span><span>€ 10,00</span></div>
            <div className="story-paper-line"><span>Btw 21%</span><span>€ 2,10</span></div>
            <div className="story-paper-total"><span>Totaal</span><span>€ 12,10</span></div>
            <div className="story-paper-beam" />
          </div>
          <div className="story-signal" aria-hidden="true"><span><ArrowRight size={18} /></span></div>
          <div className="story-ledger">
            <div className="story-ledger-header"><span>Bon controleren</span><span>12 dec.</span></div>
            <dl>
              <div><dt>Leverancier</dt><dd>Studio Papier</dd></div>
              <div><dt>Btw</dt><dd>€ 2,10</dd></div>
              <div><dt>Totaal</dt><dd>€ 12,10</dd></div>
            </dl>
          </div>
        </div>
        <figcaption>Voorbeeld: Numico vult leverancier, btw en totaal in. Jij kijkt het na.</figcaption>
      </figure>
    </section>

    <section className="container home-pilot" aria-labelledby="home-pilot-title">
      <h2 id="home-pilot-title">Probeer Numico gratis</h2>
      <Link to="/prijzen" className="button button-secondary">Bekijk de prijzen <ArrowUpRight size={17} aria-hidden="true" /></Link>
    </section>
  </>;
}
