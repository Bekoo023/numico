import { useState } from "react";
import { Link } from "react-router-dom";
import { ArrowRight, ArrowUpRight, Check, FileText, ChartNoAxesCombined, Upload, ScanLine, LayoutDashboard, MessageCircle, RotateCcw } from "lucide-react";
import "./home.css";

const features = [
  { icon: ScanLine, title: "Bonnetjes op één plek", text: "Upload een foto of PDF en controleer de herkende gegevens.", className: "feature-sage" },
  { icon: ChartNoAxesCombined, title: "Uitgaven in beeld", text: "Bekijk je uitgaven en btw per periode.", className: "feature-cream" },
  { icon: MessageCircle, title: "Stel een vraag", text: "Vraag je assistent naar je bonnen en uitgaven.", className: "feature-lilac" },
];
const steps = [
  { icon: Upload, title: "Upload je bon", text: "Een foto of PDF is genoeg." },
  { icon: ScanLine, title: "Controleer de gegevens", text: "Kloppen de leverancier, datum en bedragen?" },
  { icon: ChartNoAxesCombined, title: "Bekijk je uitgaven", text: "Na bevestiging telt je bon mee." },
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
    <section className="product-stage receipt-demo" aria-label="Interactief Numico-voorbeeld" data-step={step}>
      <div className="demo-caption"><span aria-hidden="true" /> Voorbeeld met fictieve gegevens</div>
      <div className="product-preview">
        <aside className="preview-sidebar" aria-hidden="true">
          <span className="preview-logo">n.</span><LayoutDashboard size={19} /><FileText size={19} /><ChartNoAxesCombined size={19} />
        </aside>
        <div className="preview-content">
          <div className="preview-greeting"><h2>Uitgavenoverzicht<span>.</span></h2><span className="preview-tag">Dit jaar</span></div>
          <div className="preview-stats">
            <div><span>Totale uitgaven</span><strong>€ {added ? "2.507" : "2.458"}<span>,{added ? "45" : "50"}</span></strong><small>{added ? "25" : "24"} bonnetjes</small></div>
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
          <div className="demo-ticket-header"><span>SP.</span><small>VOORBEELDBON</small></div>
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
          <h1>Je bonnetjes.<br />Je uitgaven.<br /><em>Bij elkaar.</em></h1>
          <p>Upload je bon, controleer de bedragen en houd zicht op je uitgaven.</p>
          <div className="hero-actions">
            <Link to="/register" className="button">Account aanmaken <ArrowUpRight size={18} /></Link>
            <a href="#how-it-works" className="text-link">Zo werkt het <ArrowRight size={17} /></a>
          </div>
        </div>
        <ProductPreview />
      </section>
      <section id="features" className="section container">
        <div className="section-heading"><h2>Je administratie.<br /><em>Opgeruimd.</em></h2></div>
        <div className="feature-grid">{features.map(({ icon: Icon, title, text, className }, index) => (
          <article className={`feature-card ${className}`} key={title}>
            <div className="feature-icon"><Icon size={25} aria-hidden="true" /></div>
            <span className="feature-number">0{index + 1}</span><h3>{title}</h3><p>{text}</p>
          </article>
        ))}</div>
      </section>
      <section id="how-it-works" className="workflow-section">
        <div className="container workflow-grid">
          <div><span className="eyebrow">ZO WERKT HET</span><h2>Begin met<br /><em>een bonnetje.</em></h2><Link to="/register" className="button">Account aanmaken <ArrowUpRight size={17} /></Link></div>
          <div className="steps">{steps.map(({ icon: Icon, title, text }, index) => (
            <div className="step" key={title}>
              <span className="step-icon"><Icon size={23} aria-hidden="true" /></span>
              <div><small>STAP 0{index + 1}</small><h3>{title}</h3><p>{text}</p></div>
            </div>
          ))}</div>
        </div>
      </section>
    </>
  );
}
