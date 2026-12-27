import { useState } from "react";
import { Link } from "react-router-dom";
import { ArrowRight, ArrowUpRight, Check, FileText, ChartNoAxesCombined, ScanLine, LayoutDashboard, Landmark, RotateCcw } from "lucide-react";
import "./home.css";

const features = [
  { icon: ChartNoAxesCombined, title: "Uitgaven per periode", text: "Bekijk hoeveel je hebt uitgegeven en hoeveel btw er op je bonnen staat.", className: "feature-sage" },
  { icon: Landmark, title: "Ontbrekende bonnen", text: "Importeer je bankafschrift en zie bij welke betalingen nog een bon mist.", className: "feature-cream" },
  { icon: FileText, title: "Export voor je boekhouder", text: "Download gecontroleerde bonnen met de originele bestanden in één pakket.", className: "feature-lilac" },
];
const demo = [
  { status: "Bon ontvangen", action: "Lees de bon uit", icon: ScanLine },
  { status: "Klaar voor controle", action: "Bevestig de bon", icon: Check },
  { status: "Bon verwerkt in het overzicht", action: "Opnieuw bekijken", icon: RotateCcw },
] as const;

function ProductPreview() {
  const [step, setStep] = useState(0);
  const added = step === 2;
  const { status, action, icon: ActionIcon } = demo[step];

  return (
    <section id="how-it-works" className="product-stage receipt-demo" aria-label="Numico-demo" tabIndex={-1} data-step={step}>
      <div className="demo-caption">Demo met voorbeeldgegevens</div>
      <div className="product-preview">
        <aside className="preview-sidebar" aria-hidden="true">
          <span className="preview-logo">n</span><LayoutDashboard size={19} /><FileText size={19} /><ChartNoAxesCombined size={19} />
        </aside>
        <div className="preview-content">
          <div className="preview-greeting"><h2>Uitgavenoverzicht</h2><span className="preview-tag">Dit jaar</span></div>
          <div className="preview-stats">
            <div className={added ? "demo-total is-updated" : "demo-total"}><span>Totale uitgaven</span><strong>€ {added ? "2.507" : "2.458"}<span>,{added ? "45" : "50"}</span></strong><small>{added ? "25 bonnen (+1)" : "24 bonnen"}</small></div>
            <div><span>Btw op bonnen</span><strong>€ {added ? "435" : "426"}<span>,{added ? "18" : "68"}</span></strong></div>
          </div>
          <div className="preview-chart" aria-hidden="true">
            <div className="chart-bars">{[38, 62, 48, 83, 59, 72, 53, 92, 67, 78, 61, added ? 95 : 87].map((height, index) => <div key={index}><i style={{ height: `${height}%` }} /></div>)}</div>
            <div className="chart-labels"><span>JAN</span><span>APR</span><span>JUL</span><span>OKT</span><span>DEC</span></div>
          </div>
          <div className={`demo-entry${added ? " is-added" : ""}`}>
            <span className="receipt-symbol"><FileText size={16} aria-hidden="true" /></span>
            <strong>{added ? "Studio Papier" : "Laatste bon"}</strong>
            <span>{added ? "€ 48,95" : "€ 19,95"}</span>
          </div>
        </div>
      </div>
      <div className="demo-dock">
        <div className="demo-ticket" aria-hidden="true">
          <div className="demo-ticket-header"><span>SP</span><small>VOORBEELDBON</small></div>
          <strong>Studio Papier</strong>
          <div className="demo-ticket-line"><span>Kantoorartikelen</span><span>40,45</span></div>
          <div className="demo-ticket-line"><span>Btw</span><span>8,50</span></div>
          <div className="demo-ticket-total"><span>Totaal</span><strong>€ 48,95</strong></div>
          <span className="demo-scan" />
        </div>
        <div className="demo-control">
          <p role="status">{status}{step === 1 && <small>Studio Papier · € 48,95 · btw € 8,50</small>}{added && <small>Totaal: € 2.507,45</small>}</p>
          <button type="button" className="button button-secondary demo-action" onClick={() => setStep(current => (current + 1) % demo.length)}>
            <ActionIcon size={17} aria-hidden="true" /> {action}
          </button>
        </div>
      </div>
    </section>
  );
}

export default function Home() {
  return (
    <>
      <section className="hero container">
        <div className="hero-copy">
          <h1>Je bonnen en uitgaven<br /><em>bij elkaar</em></h1>
          <p>Maak een foto van je bon. Numico leest hem uit, jij controleert de bedragen.</p>
          <div className="hero-actions">
            <Link to="/register" className="button">Account aanmaken <ArrowUpRight size={18} /></Link>
            <a href="#how-it-works" className="text-link">Probeer de demo <ArrowRight size={17} /></a>
          </div>
        </div>
        <ProductPreview />
      </section>
      <section id="features" className="section container">
        <div className="section-heading"><h2>Wat je met Numico kunt</h2></div>
        <div className="feature-grid">{features.map(({ icon: Icon, title, text, className }) => (
          <article className={`feature-card ${className}`} key={title}>
            <div className="feature-icon"><Icon size={25} aria-hidden="true" /></div>
            <h3>{title}</h3><p>{text}</p>
          </article>
        ))}</div>
      </section>
    </>
  );
}
