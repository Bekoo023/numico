import { useEffect, useState } from "react";
import { CheckCheck } from "lucide-react";
import { Link } from "react-router-dom";
import { errorMessage, money, useAdministrationApi } from "./api";
import type { Receipt, RuleOffer } from "./api";
import QuickApprove from "./QuickApprove";
import type { Approval } from "./QuickApprove";

export type ReviewReason = { code: string; label: string; detail: string; related_id?: number };
type ReviewGroup = { reason: string; label: string; count: number; items: { receipt: Receipt; reasons: ReviewReason[]; approval: Approval | null }[] };
export type ReviewResponse = { groups: ReviewGroup[]; total: number; processing: number; truncated: boolean };

// Only the receipts that still need the user, grouped by why: the most urgent group first.
export default function ReviewList({ revision, onOpen, onOpenId, onApproved }: { revision: number; onOpen: (receipt: Receipt, reasons: ReviewReason[]) => void; onOpenId: (id: number) => void; onApproved: (notice: string, offers: RuleOffer[]) => void }) {
  const api = useAdministrationApi();
  const [data, setData] = useState<ReviewResponse | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setError("");
    void api("/review-items", { signal: controller.signal }).then(response => response.json()).then(result => {
      if (!controller.signal.aborted) setData(result);
    }).catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [api, revision, attempt]);

  if (error) return <p className="admin-warning" role="alert">{error} <button onClick={() => setAttempt(value => value + 1)}>Opnieuw proberen</button></p>;
  if (!data) return <section className="dash-card" aria-busy="true"><p className="dash-muted" role="status">Controlelijst ophalen…</p></section>;

  const processing = data.processing ? `${data.processing} ${data.processing === 1 ? "bon wordt" : "bonnen worden"} nog uitgelezen.` : "";
  if (!data.total) return <section className="dash-card admin-empty review-empty"><CheckCheck size={30} /><h3>Alles is gecontroleerd</h3><p className="dash-muted">{processing || "Er staan geen bonnen meer open."}</p><Link to="/dashboard/upload" className="admin-text-button">Nieuwe bonnen uploaden</Link></section>;

  const ready = data.groups.find(group => group.reason === "ready");
  return <div className="review-list" aria-busy={loading}>
    <p className="dash-muted review-summary" aria-live="polite">{data.total} {data.total === 1 ? "bon vraagt" : "bonnen vragen"} je aandacht. {processing}</p>
    {data.truncated && <p className="admin-notice">Je ziet de eerste {data.total} bonnen. Controleer deze eerst; daarna verschijnen de volgende.</p>}
    {ready && <QuickApprove items={ready.items} onOpen={onOpen} onApproved={onApproved} />}
    {data.groups.filter(group => group !== ready).map(group => <section key={group.reason} className="dash-card review-group" aria-labelledby={`review-${group.reason}`}>
      <div className="dash-section-heading"><div><h2 id={`review-${group.reason}`}>{group.label}</h2></div><span className="dash-tag">{group.count}</span></div>
      <ul className="bulk-upload-list">{group.items.map(({ receipt, reasons }) => <li key={receipt.id}>
        <span className="bulk-upload-name"><strong>{receipt.vendor || receipt.original_name}</strong>
          <span className="review-meta">{[receipt.receipt_date ? new Date(`${receipt.receipt_date.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL") : "Geen datum", receipt.currency && receipt.total_cents !== null ? money(receipt.total_cents, receipt.currency) : "Geen bedrag", `#${receipt.id}`].join(" · ")}</span></span>
        <span className="bulk-upload-actions">
          {reasons.map(reason => reason.related_id ? <button key={reason.code} className="dash-button" onClick={() => onOpenId(reason.related_id!)}>Bon #{reason.related_id} bekijken</button> : null)}
          <button className="dash-button admin-primary" onClick={() => onOpen(receipt, reasons)}>Controleren</button>
        </span>
        <ul className="review-reasons">{reasons.map(reason => <li key={reason.code}>{reasons.length > 1 && <strong>{reason.label}: </strong>}{reason.detail}</li>)}</ul>
      </li>)}</ul>
    </section>)}
  </div>;
}
