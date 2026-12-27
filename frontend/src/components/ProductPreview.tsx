import { useState } from "react";
import { Check, FileText, ChartNoAxesCombined, ScanLine, LayoutDashboard, RotateCcw } from "lucide-react";
import "../pages/home.css";

const demo = [
  { status: "Bon ontvangen", action: "Lees de bon uit", icon: ScanLine },
  { status: "Klaar voor controle", action: "Bevestig de bon", icon: Check },
  { status: "Bon verwerkt in het overzicht", action: "Opnieuw bekijken", icon: RotateCcw },
] as const;

export default function ProductPreview({ interactive = false }: { interactive?: boolean }) {
  const [step, setStep] = useState(0);
  const added = step === 2;
  const { status, action, icon: ActionIcon } = demo[step];

  return (
    <section className="product-stage receipt-demo" aria-label={interactive ? "Bon-demo" : "Voorbeeld van het uitgavenoverzicht"} data-step={step}>
      <div className="demo-caption">Voorbeeldgegevens</div>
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
      {interactive && <div className="demo-dock">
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
      </div>}
    </section>
  );
}

