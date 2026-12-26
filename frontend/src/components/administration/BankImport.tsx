import { useEffect, useRef, useState } from "react";
import { ChevronLeft, ChevronRight, Landmark, Upload } from "lucide-react";
import { errorMessage, money, useAdministrationApi } from "./api";
import MatchSuggestions from "./MatchSuggestions";
import MissingReceipts from "./MissingReceipts";

type ImportInfo = { id: number; bank: string; original_name: string; account_iban: string | null; period_from: string | null; period_to: string | null; row_count: number; new_count: number; duplicate_count: number };
type Transaction = { id?: number; booked_on: string; amount_cents: number; currency: string; counterparty_name: string | null; counterparty_iban: string | null; description: string | null; duplicate?: boolean; receipt?: { id: number; vendor: string; match_id: number | null } | null };
type Preview = { import: ImportInfo; accounts: string[]; currencies: string[]; outgoing_count: number; skipped_count: number; sample: Transaction[] };
type TransactionPage = { data: Transaction[]; current_page: number; last_page: number; total: number };

const bankNames: Record<string, string> = { ing: "ING", rabobank: "Rabobank", revolut: "Revolut", abnamro: "ABN AMRO" };
const date = (value: string | null) => value ? new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL") : "—";

function TransactionRows({ rows, showDuplicate, onUnlink }: { rows: Transaction[]; showDuplicate?: boolean; onUnlink?: (matchId: number) => void }) {
  return <div className="admin-table-wrap" tabIndex={0} role="region" aria-label="Transacties, horizontaal schuiven voor meer kolommen"><table className="admin-table"><thead><tr><th>Datum</th><th>Tegenpartij</th><th>Omschrijving</th><th>Bedrag</th>{onUnlink && <th>Bon</th>}</tr></thead><tbody>
    {rows.map((row, index) => <tr key={row.id ?? index}>
      <td data-label="Datum">{date(row.booked_on)}</td>
      <td>{row.counterparty_name || "—"}{showDuplicate && row.duplicate && <span>Al geïmporteerd</span>}</td>
      <td data-label="Omschrijving" className="bank-description"><span title={row.description ?? undefined}>{row.description || "—"}</span></td>
      <td data-label="Bedrag" className={row.amount_cents < 0 ? "bank-out" : "bank-in"}>{money(row.amount_cents, row.currency)}</td>
      {onUnlink && <td data-label="Bon">{row.receipt ? <span className="bank-receipt">#{row.receipt.id} {row.receipt.vendor}{row.receipt.match_id && <button className="admin-text-button" onClick={() => onUnlink(row.receipt!.match_id!)}>Ontkoppelen</button>}</span> : row.amount_cents < 0 ? <span className="dash-muted">Geen bon</span> : "—"}</td>}
    </tr>)}
  </tbody></table></div>;
}

export default function BankImport({ refresh }: { refresh: number }) {
  const api = useAdministrationApi();
  const input = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState("");
  const [warning, setWarning] = useState("");
  const [direction, setDirection] = useState("");
  const [page, setPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [list, setList] = useState<{ key: string; transactions?: TransactionPage; error?: string }>();
  const requestKey = JSON.stringify([page, direction, revision, refresh]);
  const transactions = list?.key === requestKey ? list.transactions : undefined;
  const listError = list?.key === requestKey ? list.error : undefined;
  const [unlinkError, setUnlinkError] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    void api(`/bank-transactions?${new URLSearchParams({ page: String(page), ...(direction ? { direction } : {}) })}`, { signal: controller.signal })
      .then(response => response.json()).then(result => { if (!controller.signal.aborted) setList({ key: requestKey, transactions: result.transactions }); })
      .catch(error => { if (!controller.signal.aborted) setList({ key: requestKey, error: errorMessage(error) }); });
    return () => controller.abort();
  }, [api, page, direction, requestKey]);

  async function unlink(matchId: number) {
    if (!window.confirm("Deze betaling loskoppelen van de bon? Numico stelt dit paar daarna niet opnieuw voor.")) return;
    setUnlinkError("");
    try { await api(`/matches/${matchId}/unlink`, { method: "POST" }); }
    catch (error) { setUnlinkError(errorMessage(error)); }
    finally { setRevision(value => value + 1); }
  }
  async function choose(file: File | undefined) {
    if (!file || busy) return;
    setWarning(""); setNotice(""); setPreview(null);
    if (file.size === 0) { setWarning("Dit bestand is leeg. Download het afschrift opnieuw bij je bank."); return; }
    if (file.size > 5 * 1024 * 1024) { setWarning("Dit bestand is groter dan 5 MB. Exporteer een kortere periode."); return; }
    setBusy(true);
    try {
      const body = new FormData(); body.append("file", file);
      setPreview(await (await api("/bank-imports/preview", { method: "POST", body })).json());
    } catch (error) { setWarning(errorMessage(error)); }
    finally { setBusy(false); }
  }
  async function commit() {
    if (!preview || busy) return;
    setBusy(true); setWarning("");
    try {
      const result = (await (await api(`/bank-imports/${preview.import.id}/commit`, { method: "POST" })).json()).import as ImportInfo;
      setPreview(null); setPage(1); setRevision(value => value + 1);
      setNotice(`${result.new_count} ${result.new_count === 1 ? "transactie" : "transacties"} geïmporteerd.${result.duplicate_count ? ` ${result.duplicate_count} stonden er al in en zijn overgeslagen.` : ""}`);
    } catch (error) { setWarning(errorMessage(error)); }
    finally { setBusy(false); }
  }

  const info = preview?.import;
  return <>
    {!preview && <section className="admin-upload dash-card">
      <span className="admin-upload-icon"><Landmark size={27} /></span>
      <div><h2>{busy ? "Bestand controleren…" : "Bankafschrift importeren"}</h2><p>Download bij je bank je af- en bijschrijvingen en kies het bestand hier. Je ziet eerst wat er wordt geïmporteerd.</p><span>Revolut, ING of Rabobank: CSV · ABN AMRO: TXT · maximaal 5 MB</span></div>
      <button className="dash-button admin-primary" onClick={() => input.current?.click()} disabled={busy}><Upload size={16} />{busy ? "Bezig…" : "Bankbestand kiezen"}</button>
      <input className="admin-sr-only" type="file" tabIndex={-1} ref={input} accept=".csv,.txt,.tab,text/csv,text/plain" aria-label="Bankbestand kiezen" onChange={e => { const file = e.target.files?.[0]; e.target.value = ""; void choose(file); }} />
      <p className="admin-upload-privacy">Een bestand dat je eerder importeerde, mag je gerust opnieuw kiezen: betalingen die er al in staan, worden overgeslagen.</p>
    </section>}
    {warning && <p className="admin-warning" role="alert">{warning}</p>}
    {notice && <p className="admin-notice" role="status">{notice}</p>}

    {preview && info && <section className="dash-card bank-preview" aria-label="Voorvertoning import">
      <div className="dash-section-heading"><div><h2>Controleer je import</h2><p className="dash-muted">{[bankNames[info.bank] ?? info.bank, preview.accounts.join(", ")].filter(Boolean).join(" · ")} · {date(info.period_from)} t/m {date(info.period_to)}</p></div><span className="dash-tag">{info.row_count} regels</span></div>
      <p className="admin-notice"><strong>{info.new_count} nieuw</strong>{info.duplicate_count ? ` · ${info.duplicate_count} al geïmporteerd (worden overgeslagen)` : ""} · {preview.outgoing_count} uitgaven{preview.skipped_count ? ` · ${preview.skipped_count} nog niet voltooid (overgeslagen)` : ""}{preview.currencies.some(currency => currency !== "EUR") ? ` · valuta: ${preview.currencies.join(", ")}` : ""}</p>
      {info.row_count > preview.sample.length && <p className="dash-muted">Hieronder de eerste {preview.sample.length} regels.</p>}
      <TransactionRows rows={preview.sample} showDuplicate />
      <div className="admin-form-actions"><button className="dash-button" onClick={() => setPreview(null)} disabled={busy}>Annuleren</button><button className="dash-button admin-primary" onClick={() => void commit()} disabled={busy || info.new_count === 0}>{busy ? "Importeren…" : info.new_count === 0 ? "Niets nieuws om te importeren" : `${info.new_count} transacties importeren`}</button></div>
    </section>}

    {!preview && <MatchSuggestions revision={revision + refresh} onChanged={() => setRevision(value => value + 1)} />}
    {!preview && <MissingReceipts revision={revision + refresh} onChanged={() => setRevision(value => value + 1)} />}
    <section className="dash-card admin-receipts" aria-label="Banktransacties" aria-busy={!transactions && !listError}>
      <div className="dash-section-heading"><div><h2>Banktransacties</h2></div>{transactions && <span className="dash-tag">{transactions.total} {transactions.total === 1 ? "resultaat" : "resultaten"}</span>}</div>
      <div className="admin-toolbar"><label><span className="admin-sr-only">Richting filteren</span><select aria-label="Richting filteren" value={direction} onChange={e => { setDirection(e.target.value); setPage(1); }}><option value="">Alle transacties</option><option value="out">Uitgaven</option><option value="in">Inkomsten</option><option value="unmatched">Afschrijvingen zonder bon</option></select></label></div>
      {listError ? <p className="admin-warning" role="alert">{listError} <button onClick={() => setRevision(value => value + 1)}>Opnieuw proberen</button></p>
        : transactions?.data.length ? <>{unlinkError && <p className="admin-warning" role="alert">{unlinkError}</p>}<TransactionRows rows={transactions.data} onUnlink={matchId => void unlink(matchId)} /></>
        : <div className="admin-empty"><Landmark size={30} /><h3>{transactions ? direction ? "Geen transacties voor dit filter" : "Nog geen banktransacties" : "Transacties ophalen…"}</h3>{transactions && !direction && <p>Importeer hierboven een bestand van je bank.</p>}</div>}
      {!!transactions && transactions.last_page > 1 && <div className="admin-pagination"><span>Pagina {transactions.current_page} van {transactions.last_page}</span><div><button className="dash-button" aria-label="Vorige pagina" disabled={page <= 1} onClick={() => setPage(value => value - 1)}><ChevronLeft size={16} /></button><button className="dash-button" aria-label="Volgende pagina" disabled={page >= transactions.last_page} onClick={() => setPage(value => value + 1)}><ChevronRight size={16} /></button></div></div>}
    </section>
  </>;
}
