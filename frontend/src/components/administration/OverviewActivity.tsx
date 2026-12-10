import { ArrowUpRight, CheckCheck, ReceiptText } from "lucide-react";
import { Link } from "react-router-dom";
import type { ReceiptResponse, Receipt } from "./api";
import { money } from "./api";
import ReceiptStatus from "./ReceiptStatus";

export default function OverviewActivity({ data, loading, unavailable, from, to, onOpen }: { data: ReceiptResponse | null; loading: boolean; unavailable: boolean; from: string; to: string; onOpen: (receipt: Receipt) => void }) {
  const params = new URLSearchParams();
  if (from) params.set("from", from);
  if (to) params.set("to", to);
  const href = `/dashboard/bonnetjes?${params}`;
  return <div className="admin-overview-grid">
    <section className="dash-card recent-receipts" aria-busy={loading}><div className="dash-section-heading"><h2>Recente bonnetjes</h2><Link className="admin-text-button" to={href}>Bekijk alle <ArrowUpRight size={14} /></Link></div>
      {loading ? <div className="workspace-skeleton" role="status" aria-label="Bonnetjes laden">{[1, 2, 3].map(i => <div key={i} />)}</div> : unavailable ? <p className="dash-muted">Recente bonnetjes niet beschikbaar.</p> : !data?.receipts.data.length ? <div className="admin-empty"><ReceiptText size={28} /><h3>Nog geen bonnetjes in deze periode</h3><Link to="/dashboard/upload" className="admin-text-button">Voeg een bon toe</Link></div> : <div className="recent-list">{data.receipts.data.slice(0, 5).map(receipt => <button className="recent-row" key={receipt.id} onClick={() => onOpen(receipt)}><span className="recent-icon"><ReceiptText size={19} /></span><span className="recent-vendor"><strong>{receipt.vendor || receipt.original_name}</strong><span>{receipt.receipt_date ? new Date(`${receipt.receipt_date.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL") : "Datum ontbreekt"}</span></span><span className="recent-amount"><strong>{receipt.currency ? money(receipt.total_cents, receipt.currency) : "—"}</strong><ReceiptStatus status={receipt.status} /></span></button>)}</div>}
    </section>
    <section className="dash-card attention-card" aria-busy={loading}><div className="dash-section-heading"><h2>Acties voor jou</h2><CheckCheck size={19} /></div>
      {loading ? <div className="workspace-skeleton" role="status" aria-label="Acties laden"><div /><div /></div> : unavailable || !data ? <p className="dash-muted">Acties niet beschikbaar. Probeer opnieuw.</p> : <>
        {data.summary.pending > 0 ? <div className="attention-item"><span className="attention-count">{data.summary.pending}</span><div><h3>Bonnetjes controleren</h3><p>Controleer de gegevens voordat je ze opneemt in je administratie.</p><Link to={`${href}&attention=1`} className="admin-text-button">Naar je bonnetjes <ArrowUpRight size={14} /></Link></div></div> : <div className="attention-empty"><CheckCheck size={30} /><h3>{data.summary.count ? "Je bent helemaal bij" : "Klaar voor je eerste bon"}</h3><p>{data.summary.count ? "Geen openstaande controles in deze periode." : "Upload een bon. Numico helpt je met het uitlezen."}</p></div>}
        {data.summary.undated > 0 && <Link className="attention-link" to="/dashboard/bonnetjes?undated=1"><span>{data.summary.undated} bonnetjes zonder datum<small>In je volledige administratie</small></span><ArrowUpRight size={17} /></Link>}
      </>}
    </section>
  </div>;
}
