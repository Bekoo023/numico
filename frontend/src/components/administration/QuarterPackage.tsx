import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { Download } from "lucide-react";
import { errorMessage, money, useAdministrationApi } from "./api";

type Quarter = {
  year: number; quarter: number; label: string; to: string; ended: boolean; confirmed: number; open: number; missing: number;
  currencies: { currency: string; count: number; total_cents: number; vat_cents: number }[];
  bank_until: string | null; exported_at: string | null; export_outdated: boolean;
};

const day = (value: string) => new Date(value.length === 10 ? `${value}T12:00:00` : value).toLocaleDateString("nl-NL");
const key = (item: Quarter) => `${item.year}-${item.quarter}`;

// One file per quarter for the bookkeeper, with what is still missing shown before the download.
export default function QuarterPackage({ revision, onDownloaded }: { revision: number; onDownloaded: () => void }) {
  const api = useAdministrationApi();
  const [quarters, setQuarters] = useState<Quarter[]>([]);
  const [chosen, setChosen] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    void api("/quarters", { signal: controller.signal }).then(response => response.json())
      .then(result => { if (!controller.signal.aborted) { setQuarters(result.quarters); setError(""); } })
      .catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); });
    return () => controller.abort();
  }, [api, revision]);

  // The last finished quarter is the one the bookkeeper is waiting for.
  const item = quarters.find(quarter => key(quarter) === chosen) ?? quarters.find(quarter => quarter.ended && quarter.confirmed > 0) ?? quarters[0];
  if (!item) return error ? <p className="admin-warning" role="alert">{error}</p> : null;

  async function download() {
    if (busy) return;
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await api(`/quarters/${item.year}/${item.quarter}/export`);
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement("a");
      link.href = url; link.download = `numico-kwartaal-${item.year}-${item.quarter}.zip`;
      document.body.appendChild(link); link.click(); link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 60000);
      setNotice("Gedownload. Stuur het bestand door naar je boekhouder; overzicht.html vat alles samen.");
      onDownloaded();
    } catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <section className="dash-card quarter-package" aria-label="Kwartaalpakket">
    <div className="dash-section-heading"><div><h2>Voor je boekhouder</h2><p className="dash-muted">Alle bonnen, de btw en wat nog mist, in één bestand.</p></div>
      <div className="admin-toolbar"><label><span className="admin-sr-only">Kwartaal kiezen</span><select aria-label="Kwartaal kiezen" value={key(item)} disabled={busy} onChange={event => { setChosen(event.target.value); setNotice(""); setError(""); }}>{quarters.map(quarter => <option key={key(quarter)} value={key(quarter)}>{quarter.label}</option>)}</select></label></div></div>
    <ul className="quarter-facts">
      {item.currencies.map(row => <li key={row.currency}>{row.count} gecontroleerde {row.count === 1 ? "bon" : "bonnen"}: {money(row.total_cents, row.currency)}, waarvan {money(row.vat_cents, row.currency)} btw</li>)}
      {!item.confirmed && <li>Nog geen gecontroleerde bonnen</li>}
      {item.open > 0 && <li>{item.open} {item.open === 1 ? "bon telt" : "bonnen tellen"} nog niet mee. <Link className="admin-text-button" to="/dashboard/controleren">Nu controleren</Link></li>}
      {item.missing > 0 && <li>Van {item.missing} {item.missing === 1 ? "betaling" : "betalingen"} mist nog een bon. <Link className="admin-text-button" to="/dashboard/bank">Bekijken</Link></li>}
      <li>{item.bank_until ? `Laatste bankbetaling in dit kwartaal: ${day(item.bank_until)}` : "Geen bankgegevens van dit kwartaal, dus missende bonnen zijn niet te zien."} {!item.bank_until && <Link className="admin-text-button" to="/dashboard/bank">Importeren</Link>}</li>
      {!item.ended && <li>Dit kwartaal loopt nog tot en met {day(item.to)}.</li>}
    </ul>
    {error && <p className="admin-warning" role="alert">{error}</p>}
    {notice ? <p className="admin-notice" role="status">{notice}</p> : item.exported_at && <p className={item.export_outdated ? "admin-warning" : "dash-muted"}>Gedownload op {day(item.exported_at)}.{item.export_outdated && " Daarna is er iets veranderd: download het opnieuw."}</p>}
    <button className="dash-button admin-primary" disabled={busy || !item.confirmed} onClick={() => void download()}><Download size={16} />{busy ? "Pakket maken…" : "Kwartaalpakket downloaden"}</button>
  </section>;
}
