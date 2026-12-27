import { FileText, ChartNoAxesCombined, LayoutDashboard } from "lucide-react";
import "../pages/home.css";

export default function ProductPreview() {
  return (
    <section className="product-stage receipt-demo" aria-label="Voorbeeld van het uitgavenoverzicht">
      <div className="demo-caption">Voorbeeldgegevens</div>
      <div className="product-preview">
        <aside className="preview-sidebar" aria-hidden="true">
          <span className="preview-logo">n</span><LayoutDashboard size={19} /><FileText size={19} /><ChartNoAxesCombined size={19} />
        </aside>
        <div className="preview-content">
          <div className="preview-greeting"><h2>Uitgavenoverzicht</h2><span className="preview-tag">Dit jaar</span></div>
          <div className="preview-stats">
            <div><span>Totale uitgaven</span><strong>€ 2.458<span>,50</span></strong><small>24 bonnen</small></div>
            <div><span>Btw op bonnen</span><strong>€ 426<span>,68</span></strong></div>
          </div>
          <div className="preview-chart" aria-hidden="true">
            <div className="chart-bars">{[38, 62, 48, 83, 59, 72, 53, 92, 67, 78, 61, 87].map((height, index) => <div key={index}><i style={{ height: `${height}%` }} /></div>)}</div>
            <div className="chart-labels"><span>JAN</span><span>APR</span><span>JUL</span><span>OKT</span><span>DEC</span></div>
          </div>
          <div className="demo-entry">
            <span className="receipt-symbol"><FileText size={16} aria-hidden="true" /></span>
            <strong>Laatste bon</strong>
            <span>€ 19,95</span>
          </div>
        </div>
      </div>
    </section>
  );
}

