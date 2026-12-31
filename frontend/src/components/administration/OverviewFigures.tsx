import { Link } from "react-router-dom";
import { money } from "./api";
import type { Receipt, ReceiptResponse } from "./api";
import ReceiptStatus from "./ReceiptStatus";

const day = (value: string) => new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "short" });

/** The amounts of the chosen period, where they went and the latest receipts. */
export default function OverviewFigures({ data, stale, onOpen }: { data: ReceiptResponse | null; stale: boolean; onOpen: (receipt: Receipt) => void }) {
  if (!data) return <div className="workspace-skeleton" role="status" aria-label="Cijfers ophalen"><div /><div /></div>;
  const { summary, receipts } = data;
  const euro = summary.currencies.find(item => item.currency === "EUR");
  const sorted = summary.categories.map(item => ({ name: item.category || "Zonder categorie", cents: Number(item.total_cents) }))
    .filter(item => item.cents > 0).sort((a, b) => b.cents - a.cents);
  const rest = sorted.slice(5).reduce((sum, item) => sum + item.cents, 0);
  const categories = rest ? [...sorted.slice(0, 5), { name: "Andere categorieën", cents: rest }] : sorted;
  const largest = Math.max(...categories.map(item => item.cents), 1);

  return <div className={stale ? "overview-figures is-stale" : "overview-figures"} aria-busy={stale}>
    <dl className="figure-row dash-card">
      <div className="figure-main"><dt>Uitgaven inclusief btw</dt><dd>{money(euro?.total_cents ?? 0)}</dd></div>
      <div><dt>Btw op je bonnen</dt><dd>{money(euro?.vat_cents ?? 0)}</dd></div>
      <div><dt>Gecontroleerde bonnen</dt><dd>{summary.confirmed}<small> van {summary.count}</small></dd></div>
    </dl>
    {summary.currencies.filter(item => item.currency !== "EUR").map(item => <p className="admin-notice" key={item.currency}>{item.currency}: {money(item.total_cents, item.currency)} uitgaven · {money(item.vat_cents, item.currency)} btw.</p>)}
    {summary.undated > 0 && <p className="admin-notice"><Link to="/dashboard/bonnetjes?undated=1">{summary.undated} {summary.undated === 1 ? "bon" : "bonnen"} zonder datum</Link></p>}
    {receipts.data.length > 0 && <div className="overview-columns">
      <section className="dash-card" aria-labelledby="overview-latest">
        <div className="dash-section-heading"><h2 id="overview-latest">Laatste bonnen</h2><Link className="admin-text-button" to="/dashboard/bonnetjes">Bekijk alle</Link></div>
        <ul className="latest-list">{receipts.data.slice(0, 5).map(receipt => <li key={receipt.id}><button onClick={() => onOpen(receipt)}>
          <span className="latest-date">{receipt.receipt_date ? day(receipt.receipt_date) : "—"}</span>
          <strong>{receipt.vendor || receipt.original_name}</strong>
          {receipt.status !== "confirmed" && <ReceiptStatus status={receipt.status} />}
          <span className="latest-amount">{receipt.currency ? money(receipt.total_cents, receipt.currency) : "—"}</span>
        </button></li>)}</ul>
      </section>
      {categories.length > 0 && <section className="dash-card" aria-labelledby="overview-categories">
        <div className="dash-section-heading"><h2 id="overview-categories">Per categorie</h2></div>
        <ul className="category-bars">{categories.map(item => <li key={item.name}>
          <span>{item.name}</span><span>{money(item.cents)}</span>
          <i aria-hidden="true" style={{ width: `${Math.max(1, item.cents / largest * 100)}%` }} />
        </li>)}</ul>
      </section>}
    </div>}
  </div>;
}
