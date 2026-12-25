import { useEffect, useState } from "react";
import { errorMessage, useAdministrationApi } from "./api";

type ExportItem = { id: number; period_from: string | null; period_to: string | null; receipt_count: number; stale_at: string | null; created_at: string };

const day = (value: string) => new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL");
function period(item: ExportItem) {
  if (item.period_from && item.period_to) return `${day(item.period_from)} t/m ${day(item.period_to)}`;
  if (item.period_from) return `Vanaf ${day(item.period_from)}`;
  return item.period_to ? `Tot en met ${day(item.period_to)}` : "Alle bonnen";
}

// Shows which earlier downloads no longer match the administration.
export default function ExportHistory({ revision }: { revision: number }) {
  const api = useAdministrationApi();
  const [items, setItems] = useState<ExportItem[]>([]);
  const [error, setError] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    void api("/exports", { signal: controller.signal }).then(response => response.json())
      .then(result => { if (!controller.signal.aborted) { setItems(result.exports); setError(""); } })
      .catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); });
    return () => controller.abort();
  }, [api, revision]);

  if (error) return <p className="admin-warning" role="alert">{error}</p>;
  if (!items.length) return null;
  return <section className="dash-card export-history" aria-label="Eerdere exports">
    <div className="dash-section-heading"><div><h2>Eerdere exports</h2>{items.some(item => item.stale_at) && <p className="dash-muted">Bij ‘mogelijk verouderd’ is daarna een bon aangepast of teruggedraaid. Exporteer die periode opnieuw.</p>}</div></div>
    <ul className="bulk-upload-list">{items.map(item => <li key={item.id}>
      <span className="bulk-upload-name"><strong>{period(item)}</strong><span className="review-meta">Gemaakt op {new Date(item.created_at).toLocaleDateString("nl-NL")} · {item.receipt_count} {item.receipt_count === 1 ? "bon" : "bonnen"}</span></span>
      <span className={item.stale_at ? "rules-status" : "rules-status rules-on"}>{item.stale_at ? "Mogelijk verouderd" : "Actueel"}</span>
    </li>)}</ul>
  </section>;
}
