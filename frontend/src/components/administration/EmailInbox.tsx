import { useEffect, useState } from "react";
import { Copy, Mail } from "lucide-react";
import { errorMessage, jsonRequest, useAdministrationApi } from "./api";

type Attachment = { attachment_index: number; status: string; reason: string | null; filename: string | null; receipt_id: number | null };
type Delivery = { id: number; received_at: string; status: string; reason: string | null; attachments: Attachment[] };
type InboxResponse = { available: boolean; address: string | null; created_at: string | null; account_email: string; extra_senders: string[]; deliveries: Delivery[] };

const reasons: Record<string, string> = {
  sender: "verstuurd vanaf een adres dat je niet hebt toegestaan",
  unverified: "de afzender kon niet worden gecontroleerd",
  limit: "te veel mails vandaag",
  no_attachments: "geen bijlage gevonden",
  too_many: "meer dan 10 bijlagen",
  revoked: "het adres was uitgezet",
  error: "ophalen mislukt; stuur de mail opnieuw",
  type: "geen pdf of foto",
  unsafe: "pdf met scripts of ingesloten bestanden",
  encrypted: "pdf met wachtwoord",
  too_small: "te klein voor een bon",
  too_large: "groter dan 10 MB",
  source: "onbekende bron",
  empty: "leeg bestand",
};
const mailStatus = (delivery: Delivery) => delivery.status === "queued" ? "Wordt verwerkt" : delivery.status === "processed" ? "Verwerkt" : `Niet verwerkt: ${reasons[delivery.reason ?? ""] ?? "onbekende reden"}`;
const attachmentStatus = (attachment: Attachment) => attachment.status === "accepted" ? "nieuwe bon" : attachment.status === "duplicate" ? "stond er al" : attachment.status === "queued" ? "bezig" : `geweigerd: ${reasons[attachment.reason ?? ""] ?? "onbekende reden"}`;

// Forward receipts by e-mail; they arrive as ordinary uploads that still need checking.
export default function EmailInbox({ refresh }: { refresh: number }) {
  const api = useAdministrationApi();
  const [data, setData] = useState<InboxResponse | null>(null);
  const [revision, setRevision] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [senders, setSenders] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    void api("/inbox", { signal: controller.signal }).then(response => response.json())
      .then((result: InboxResponse) => { if (!controller.signal.aborted) { setData(result); setSenders(result.extra_senders.join(", ")); } })
      .catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); });
    return () => controller.abort();
  }, [api, refresh, revision]);

  async function run(action: () => Promise<unknown>, success: string) {
    if (busy) return;
    setBusy(true); setError(""); setNotice("");
    try { await action(); setNotice(success); }
    catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); setRevision(value => value + 1); }
  }

  async function copy(address: string) {
    try { await navigator.clipboard.writeText(address); setNotice("Adres gekopieerd."); }
    catch { setNotice("Kopiëren lukte niet. Selecteer het adres en kopieer het zelf."); }
  }

  if (!data) return error ? <p className="admin-warning" role="alert">{error}</p> : null;
  if (!data.available) return null;
  const list = senders.split(/[\s,;]+/).map(value => value.trim()).filter(Boolean);
  return <section className="dash-card email-inbox" aria-label="Bonnen mailen">
    <div className="dash-section-heading"><div><h2><Mail size={17} aria-hidden="true" /> Bonnen mailen</h2><p className="dash-muted">Stuur een mail met je bonnen als pdf of foto naar je eigen Numico-adres. Ze komen hier binnen zoals een upload; je controleert ze daarna zelf.</p></div></div>
    {data.address ? <>
      <div className="email-inbox-address"><code>{data.address}</code><button className="dash-button" onClick={() => void copy(data.address!)}><Copy size={14} />Kopiëren</button></div>
      <p className="dash-muted">Alleen mail vanaf <strong>{data.account_email}</strong>{data.extra_senders.length ? <> en {data.extra_senders.join(", ")}</> : null} wordt verwerkt. Maximaal 10 bijlagen per mail, elk tot 10 MB.</p>
      <form className="admin-form email-inbox-senders" onSubmit={event => { event.preventDefault(); void run(() => api("/inbox/senders", jsonRequest("PUT", { senders: list })), "Toegestane afzenders opgeslagen."); }}>
        <label>Ook toestaan vanaf (optioneel, max. 5, gescheiden door komma's)<input value={senders} placeholder="bijvoorbeeld boekhouding@jouwbedrijf.nl" onChange={e => setSenders(e.target.value)} /></label>
        <div className="admin-form-actions">
          <button type="button" className="admin-text-button" disabled={busy} onClick={() => { if (window.confirm("Een nieuw adres maken? Het huidige adres werkt dan direct niet meer.")) void run(() => api("/inbox", { method: "POST" }), "Je hebt een nieuw adres. Het oude werkt niet meer."); }}>Nieuw adres</button>
          <button type="button" className="admin-text-button" disabled={busy} onClick={() => { if (window.confirm("Bonnen mailen uitzetten? Mail naar dit adres wordt dan niet meer verwerkt.")) void run(() => api("/inbox", { method: "DELETE" }), "Bonnen mailen staat uit."); }}>Uitzetten</button>
          <button type="submit" className="dash-button" disabled={busy}>Afzenders opslaan</button>
        </div>
      </form>
    </> : <div className="admin-form-actions email-inbox-start"><button className="dash-button admin-primary" disabled={busy} onClick={() => void run(() => api("/inbox", { method: "POST" }), "Je persoonlijke adres staat klaar.")}><Mail size={15} />Mijn mailadres maken</button></div>}
    {error && <p className="admin-warning" role="alert">{error}</p>}
    {notice && <p className="admin-notice" role="status">{notice}</p>}
    {!!data.deliveries.length && <><h3 className="email-inbox-title">Laatst ontvangen</h3><ul className="bulk-upload-list">{data.deliveries.map(delivery => <li key={delivery.id}>
      <span className="bulk-upload-name"><strong>{new Date(delivery.received_at).toLocaleString("nl-NL", { dateStyle: "medium", timeStyle: "short" })}</strong><span className="review-meta">{mailStatus(delivery)}</span></span>
      {!!delivery.attachments.length && <small className="review-reasons">{delivery.attachments.map(a => `${a.filename || `bijlage ${a.attachment_index}`}: ${attachmentStatus(a)}${a.receipt_id ? ` (bon #${a.receipt_id})` : ""}`).join(" · ")}</small>}
    </li>)}</ul></>}
  </section>;
}
