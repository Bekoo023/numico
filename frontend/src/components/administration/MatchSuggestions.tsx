import { useEffect, useState } from "react";
import { Check, Link2, X } from "lucide-react";
import { Link } from "react-router-dom";
import { errorMessage, money, useAdministrationApi } from "./api";

type Suggestion = {
  id: number; score: number; alternatives: number; days_apart: number;
  receipt: { id: number; vendor: string | null; original_name: string; receipt_date: string; total_cents: number; currency: string; status: string };
  transaction: { id: number; booked_on: string; amount_cents: number; currency: string; counterparty_name: string | null; description: string | null };
};
type MatchResponse = { paused: boolean; suggestions: Suggestion[]; unmatched_payments: number; linked: number; confirmed_without_payment: number };

const date = (value: string) => new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL");
const apart = (days: number) => days === 0 ? "zelfde dag" : days > 0 ? `${days} ${days === 1 ? "dag" : "dagen"} na de bon` : `${-days} ${days === -1 ? "dag" : "dagen"} vóór de bon`;

// Numico suggests which payment belongs to which receipt; every link is the user's choice.
export default function MatchSuggestions({ revision, onChanged }: { revision: number; onChanged: () => void }) {
  const api = useAdministrationApi();
  const [data, setData] = useState<MatchResponse | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState<number | null>(null);
  const [notice, setNotice] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    setError("");
    void api("/matches", { signal: controller.signal }).then(response => response.json())
      .then(result => { if (!controller.signal.aborted) setData(result); })
      .catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); });
    return () => controller.abort();
  }, [api, revision]);

  async function decide(suggestion: Suggestion, action: "accept" | "reject") {
    if (busy) return;
    setBusy(suggestion.id); setNotice(""); setError("");
    try {
      await api(`/matches/${suggestion.id}/${action}`, { method: "POST" });
      setNotice(action === "accept" ? `Gekoppeld: ${suggestion.receipt.vendor || suggestion.receipt.original_name} aan de betaling van ${date(suggestion.transaction.booked_on)}.` : "Voorstel verwijderd. Het komt niet terug.");
      onChanged();
    } catch (error) { setError(errorMessage(error)); onChanged(); }
    finally { setBusy(null); }
  }

  if (!data) return error ? <p className="admin-warning" role="alert">{error}</p> : null;
  const facts = [`${data.linked} gekoppeld`, `${data.unmatched_payments} ${data.unmatched_payments === 1 ? "afschrijving" : "afschrijvingen"} zonder bon`, data.confirmed_without_payment ? `${data.confirmed_without_payment} gecontroleerde ${data.confirmed_without_payment === 1 ? "bon" : "bonnen"} zonder betaling` : ""].filter(Boolean);

  return <section className="dash-card match-suggestions" aria-label="Betalingen koppelen">
    <div className="dash-section-heading"><div><h2>Koppelen</h2><p className="dash-muted">{facts.join(" · ")}</p></div><span className="dash-tag">{data.suggestions.length} {data.suggestions.length === 1 ? "voorstel" : "voorstellen"}</span></div>
    {error && <p className="admin-warning" role="alert">{error}</p>}
    {notice && <p className="admin-notice" role="status">{notice}</p>}
    {data.paused ? <p className="dash-muted">Koppelvoorstellen staan uit. Je bestaande koppelingen blijven staan. <Link to="/dashboard/regels">Bekijk de schakelaar bij Regels</Link></p> : !data.suggestions.length ? <p className="dash-muted">Geen nieuwe voorstellen. Numico koppelt een bon aan een afschrijving met precies hetzelfde bedrag en dezelfde valuta, van 5 dagen vóór tot 35 dagen na de bondatum.</p>
      : <ul className="bulk-upload-list">{data.suggestions.map(suggestion => <li key={suggestion.id}>
        <span className="bulk-upload-name match-pair">
          <span><strong>{suggestion.receipt.vendor || suggestion.receipt.original_name}</strong><span className="review-meta">Bon #{suggestion.receipt.id} · {date(suggestion.receipt.receipt_date)} · {money(suggestion.receipt.total_cents, suggestion.receipt.currency)}</span></span>
          <Link2 size={16} aria-hidden="true" />
          <span><strong>{suggestion.transaction.counterparty_name || "Afschrijving"}</strong><span className="review-meta">{date(suggestion.transaction.booked_on)} · {money(suggestion.transaction.amount_cents, suggestion.transaction.currency)} · {apart(suggestion.days_apart)}</span></span>
        </span>
        <span className="bulk-upload-actions">
          <button className="dash-button" disabled={busy !== null} onClick={() => void decide(suggestion, "reject")}><X size={14} />Niet juist</button>
          <button className="dash-button admin-primary" disabled={busy !== null} onClick={() => void decide(suggestion, "accept")}><Check size={14} />{busy === suggestion.id ? "Bezig…" : "Koppelen"}</button>
        </span>
        {suggestion.alternatives > 0 && <small className="review-reasons">Er passen {suggestion.alternatives + 1} afschrijvingen bij deze bon. Kies er één; het bedrag telt maar één keer.</small>}
        {suggestion.transaction.description && <small className="review-reasons match-description" title={suggestion.transaction.description}>{suggestion.transaction.description}</small>}
      </li>)}</ul>}
  </section>;
}
