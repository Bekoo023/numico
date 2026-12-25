import { useEffect, useState } from "react";
import type { ReactNode } from "react";
import { errorMessage, jsonRequest, money, useAdministrationApi } from "./api";

type Payment = { id: number; booked_on: string; amount_cents: number; currency: string; counterparty_name: string | null; description: string | null; no_receipt: "once" | "always" | null };
type MissingResponse = { paused: boolean; days: number; total: number; items: Payment[]; skipped: Payment[] };

const date = (value: string) => new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL");
const name = (payment: Payment) => payment.counterparty_name || "Afschrijving";

// Payments without a receipt. The weekly mail lists the same ones, so clicking one away also stops the reminder.
export default function MissingReceipts({ revision, onChanged }: { revision: number; onChanged: () => void }) {
  const api = useAdministrationApi();
  const [data, setData] = useState<MissingResponse | null>(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const controller = new AbortController();
    setError("");
    void api("/missing-receipts", { signal: controller.signal }).then(response => response.json())
      .then(result => { if (!controller.signal.aborted) setData(result); })
      .catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); });
    return () => controller.abort();
  }, [api, revision]);

  async function choose(payment: Payment, scope: "once" | "always" | null) {
    if (busy) return;
    setBusy(true); setNotice(""); setError("");
    try {
      await api(`/bank-transactions/${payment.id}/no-receipt`, jsonRequest("PUT", { scope }));
      setNotice(scope === "always" ? `Bij ${name(payment)} vraagt Numico niet meer om een bon.` : scope === "once" ? `De betaling aan ${name(payment)} heeft geen bon nodig.` : `Bij ${name(payment)} let Numico weer op een bon.`);
      onChanged();
    } catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); }
  }

  if (!data) return error ? <p className="admin-warning" role="alert">{error}</p> : null;
  if (data.paused || (!data.total && !data.skipped.length && !notice)) return null;
  const row = (payment: Payment, actions: ReactNode) => <li key={payment.id}>
    <span className="bulk-upload-name"><strong>{name(payment)}</strong><span className="review-meta">{date(payment.booked_on)} · {money(-payment.amount_cents, payment.currency)}</span></span>
    <span className="bulk-upload-actions">{actions}</span>
    {payment.description && <small className="review-reasons match-description" title={payment.description}>{payment.description}</small>}
  </li>;

  return <section className="dash-card match-suggestions" aria-label="Missende bonnen">
    <div className="dash-section-heading"><div><h2>Missende bonnen</h2><p className="dash-muted">Betalingen van de laatste {data.days} dagen waar nog geen bon bij zit. Upload de bon, of geef aan dat er geen nodig is.</p></div><span className="dash-tag">{data.total}</span></div>
    {error && <p className="admin-warning" role="alert">{error}</p>}
    {notice && <p className="admin-notice" role="status">{notice}</p>}
    {data.items.length ? <ul className="bulk-upload-list">{data.items.map(payment => row(payment, <>
      <button className="dash-button" disabled={busy} onClick={() => void choose(payment, "once")}>Geen bon nodig</button>
      {payment.counterparty_name && <button className="dash-button" disabled={busy} aria-label={`Nooit een bon nodig van ${payment.counterparty_name}`} onClick={() => void choose(payment, "always")}>Nooit nodig</button>}
    </>))}</ul> : <p className="dash-muted">Er missen geen bonnen.</p>}
    {data.total > data.items.length && <p className="dash-muted">Dit zijn de nieuwste {data.items.length} van {data.total}.</p>}
    {!!data.skipped.length && <details><summary>Geen bon nodig ({data.skipped.length})</summary><ul className="bulk-upload-list">{data.skipped.map(payment => row(payment, <>
      <span className="review-meta">{payment.no_receipt === "always" ? "Nooit nodig" : "Alleen deze"}</span>
      <button className="dash-button" disabled={busy} onClick={() => void choose(payment, null)}>Terugzetten</button>
    </>))}</ul></details>}
  </section>;
}
