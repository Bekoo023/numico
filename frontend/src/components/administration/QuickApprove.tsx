import { useState } from "react";
import { CheckCheck } from "lucide-react";
import { errorMessage, jsonRequest, money, useAdministrationApi } from "./api";
import type { Receipt, RuleOffer } from "./api";
import type { ReviewReason } from "./ReviewList";

export type Approval = { token: string; category: string; from_rule: boolean; payment: { match_id: number; booked_on: string; counterparty_name: string | null } | null };
type Item = { receipt: Receipt; reasons: ReviewReason[]; approval: Approval | null };

const LIMIT = 100;
const day = (value: string) => new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL");
const bons = (count: number) => `${count} ${count === 1 ? "bon" : "bonnen"}`;

// Receipts without points of attention: everything that will be saved is visible in the row itself.
export default function QuickApprove({ items, onOpen, onApproved }: { items: Item[]; onOpen: (receipt: Receipt, reasons: ReviewReason[]) => void; onApproved: (notice: string, offers: RuleOffer[]) => void }) {
  const api = useAdministrationApi();
  const [excluded, setExcluded] = useState<Set<number>>(() => new Set());
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const chosen = items.filter(item => item.approval && !excluded.has(item.receipt.id));
  const batch = chosen.slice(0, LIMIT);
  const total = batch.reduce((sum, item) => sum + (item.receipt.total_cents ?? 0), 0);

  function toggle(id: number) {
    setExcluded(current => { const next = new Set(current); if (!next.delete(id)) next.add(id); return next; });
  }

  async function approve() {
    if (busy || !batch.length) return;
    setBusy(true); setError("");
    try {
      const result = await (await api("/review-items/approve", jsonRequest("POST", { items: batch.map(item => ({ id: item.receipt.id, token: item.approval!.token })) }))).json();
      const parts = [result.approved.length ? `${bons(result.approved.length)} goedgekeurd${result.linked ? `, waarvan ${result.linked} aan een betaling gekoppeld` : ""}.` : "Er is niets goedgekeurd.",
        result.skipped.length ? `${bons(result.skipped.length)} overgeslagen, omdat er intussen iets is veranderd. Bekijk ${result.skipped.length === 1 ? "hem" : "ze"} opnieuw.` : ""];
      onApproved(parts.filter(Boolean).join(" "), result.rule_offers);
    } catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <section className="dash-card review-group" aria-labelledby="review-ready">
    <div className="dash-section-heading"><div><h2 id="review-ready">Klaar om goed te keuren</h2><p className="dash-muted">Numico zag hier niets bijzonders. Loop de lijst na en haal het vinkje weg bij een bon die je eerst wilt bekijken.</p></div><span className="dash-tag">{items.length}</span></div>
    <ul className="bulk-upload-list">{items.map(({ receipt, reasons, approval }) => <li key={receipt.id}>
      <label className="quick-approve-row"><input type="checkbox" checked={Boolean(approval) && !excluded.has(receipt.id)} disabled={busy || !approval} onChange={() => toggle(receipt.id)} />
        <span className="bulk-upload-name"><strong>{receipt.vendor || receipt.original_name}</strong>
          <span className="review-meta">{receipt.receipt_date ? day(receipt.receipt_date) : ""} · {money(receipt.total_cents, receipt.currency ?? "EUR")} · btw {money(receipt.vat_cents, receipt.currency ?? "EUR")}</span>
          {approval && <span className="review-meta">{approval.category}{approval.from_rule ? " (jouw regel)" : ""}{approval.payment ? ` · wordt gekoppeld aan ${approval.payment.counterparty_name || "de betaling"}, ${day(approval.payment.booked_on)}` : ""}</span>}</span></label>
      <span className="bulk-upload-actions"><button className="dash-button" disabled={busy} aria-label={`Bekijk bon van ${receipt.vendor || receipt.original_name}`} onClick={() => onOpen(receipt, reasons)}>Bekijken</button></span>
    </li>)}</ul>
    {error && <p className="admin-warning" role="alert">{error}</p>}
    <div className="admin-form-actions quick-approve-actions"><button className="dash-button admin-primary" disabled={busy || !batch.length} onClick={() => void approve()}><CheckCheck size={16} />{busy ? "Bezig…" : batch.length ? `${bons(batch.length)} goedkeuren · ${money(total)}` : "Kies minstens één bon"}</button></div>
  </section>;
}
