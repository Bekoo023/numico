import { useCallback, useEffect, useRef, useState } from "react";
import { Camera, Download, ChevronLeft, ChevronRight, FileText, ReceiptText, Search, Upload, Wallet } from "lucide-react";
import { errorMessage, money, statusLabels, useAdministrationApi } from "./api";
import type { Receipt, ReceiptResponse, RuleOffer } from "./api";
import RuleOffers from "./RuleOffers";
import ReceiptEditor from "./ReceiptEditor";
import PeriodFilter from "./PeriodFilter";
import OverviewActivity from "./OverviewActivity";
import ReceiptStatus from "./ReceiptStatus";
import BulkUpload, { BATCH_LIMIT } from "./BulkUpload";
import EmailInbox from "./EmailInbox";
import ExportHistory from "./ExportHistory";
import QuarterPackage from "./QuarterPackage";
import ReviewList from "./ReviewList";
import type { ReviewReason } from "./ReviewList";
import { Link, useSearchParams } from "react-router-dom";
import "./administration.css";

// A failed or stuck background extraction, carrying the receipt as the server last reported it.
class ExtractionError extends Error {
  receipt: Receipt;
  constructor(message: string, receipt: Receipt) { super(message); this.receipt = receipt; }
}

export default function Administration({ refresh, view }: { refresh: number; view: "overview" | "upload" | "receipts" | "review" }) {
  const api = useAdministrationApi();
  const [routeParams] = useSearchParams();
  const [attention, setAttention] = useState(routeParams.get("attention") === "1");
  const [undated, setUndated] = useState(routeParams.get("undated") === "1");
  const [snapshot, setSnapshot] = useState<{ data: ReceiptResponse; from: string; to: string } | null>(null);
  const data = snapshot?.data ?? null;
  const [loading, setLoading] = useState(true);
  const [figuresOpen, setFiguresOpen] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [revision, setRevision] = useState(0);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState("");
  const [from, setFrom] = useState(routeParams.get("from") || "");
  const [to, setTo] = useState(routeParams.get("to") || "");
  const [uploading, setUploading] = useState(false);
  const [uploadStatus, setUploadStatus] = useState("");
  const [uploadStep, setUploadStep] = useState(0);
  const [selected, setSelected] = useState<Receipt | null>(null);
  const [selectedReasons, setSelectedReasons] = useState<ReviewReason[]>([]);
  const input = useRef<HTMLInputElement>(null);
  const camera = useRef<HTMLInputElement>(null);
  // The approve button is below a long list: bring the result and the question into view.
  const feedback = useRef<HTMLDivElement>(null);
  const [offers, setOffers] = useState<RuleOffer[]>([]);
  const [exporting, setExporting] = useState(false);
  const [dragging, setDragging] = useState(false);
  const uploadLimit = data?.upload_max_bytes ?? 10 * 1024 * 1024;
  const uploadLimitLabel = (uploadLimit / 1024 / 1024).toLocaleString("nl-NL", { maximumFractionDigits: 1 });
  const invalidDates = Boolean(from && to && from > to);
  // Stable, so the upload list does not restart its polling on every render.
  const reload = useCallback(() => setRevision(value => value + 1), []);
  const [bulk, setBulk] = useState<{ files: File[]; nonce: number }>({ files: [], nonce: 0 });

  const canExport = !exporting && !invalidDates && !loading && !error
    && snapshot?.from === from && snapshot?.to === to && Boolean(data?.summary.confirmed);

  async function exportReceipts() {
    if (!canExport) return;
    setExporting(true); setNotice("");
    try {
      const params = new URLSearchParams();
      if (from) params.set("from", from);
      if (to) params.set("to", to);
      const response = await api(`/receipts/export?${params}`);
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement("a");
      link.href = url; link.download = "numico-bonnen.zip";
      document.body.appendChild(link); link.click(); link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 60000);
      setNotice("Export gedownload: bonnetjes.csv en de originele bestanden zitten in het ZIP-bestand.");
      reload();
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setExporting(false); }
  }

  useEffect(() => { const timer = setTimeout(() => { setQuery(search); setPage(1); }, 250); return () => clearTimeout(timer); }, [search]);
  useEffect(() => {
    if (invalidDates || (view === "overview" && !figuresOpen)) return;
    const controller = new AbortController();
    const params = new URLSearchParams({ page: String(page), search: query, status });
    if (from) params.set("from", from);
    if (to) params.set("to", to);
    if (attention) params.set("attention", "1");
    if (undated) params.set("undated", "1");
    setLoading(true); setError("");
    void api(`/receipts?${params}`, { signal: controller.signal }).then(response => response.json()).then(result => {
      if (!controller.signal.aborted) setSnapshot({ data: result, from, to });
    }).catch(error => { if (!controller.signal.aborted) setError(errorMessage(error)); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [api, page, query, status, from, to, revision, refresh, invalidDates, attention, undated, view, figuresOpen]);

  // With background extraction the server answers 202: poll until the receipt leaves "processing".
  async function waitForExtraction(receipt: Receipt) {
    const deadline = Date.now() + 6 * 60_000;
    let current = receipt;
    while (current.status === "processing") {
      if (Date.now() > deadline) throw new ExtractionError("Het uitlezen duurt langer dan verwacht. Je bon staat bij Bonnetjes; kijk straks opnieuw.", current);
      await new Promise(resolve => setTimeout(resolve, 2000));
      current = (await (await api(`/receipts/${receipt.id}`)).json()).receipt;
    }
    if (current.status === "failed" || current.status === "uploaded") throw new ExtractionError(current.error || "Het uitlezen is niet gelukt.", current);
    return current;
  }
  async function extract(receipt: Receipt) {
    try {
      const response = await api(`/receipts/${receipt.id}/extract`, { method: "POST" });
      const result = await response.json();
      setSelected(response.status === 202 ? await waitForExtraction(result.receipt) : result.receipt);
    } finally { reload(); }
  }
  // One file keeps the guided single-receipt flow; several go to the upload list.
  function chooseFiles(list: FileList | File[] | null | undefined) {
    const files = Array.from(list ?? []);
    if (files.length === 1) void upload(files[0]);
    else if (files.length > 1) setBulk(current => ({ files, nonce: current.nonce + 1 }));
  }
  async function openReceipt(id: number) {
    try { setSelected((await (await api(`/receipts/${id}`)).json()).receipt); }
    catch (error) { setNotice(errorMessage(error)); }
  }
  async function upload(file: File | undefined) {
    if (!file || uploading) return;
    setUploadStep(0);
    if (!["image/jpeg", "image/png", "image/webp", "application/pdf"].includes(file.type)) { setNotice("Kies een JPG, PNG, WebP of PDF."); return; }
    if (file.size === 0) { setNotice("Dit bestand is leeg. Kies een ander bestand of maak een nieuwe foto."); return; }
    if (file.size > uploadLimit) { setNotice(`Je bestand mag op deze server maximaal ${uploadLimitLabel} MB zijn.`); return; }
    setUploading(true); setUploadStep(1); setNotice(""); setUploadStatus("Bonnetje veilig opslaan…");
    try {
      const body = new FormData(); body.append("file", file);
      const response = await api("/receipts", { method: "POST", body });
      const result = await response.json();
      reload();
      if (result.duplicate) { setUploadStep(0); setNotice("Dit bestand staat al in je administratie. De bestaande bon is geopend."); setSelected(result.receipt); }
      else {
        setUploadStep(2); setUploadStatus("Leverancier, datum, bedragen en btw worden uitgelezen…");
        try { await extract(result.receipt); setUploadStep(3); setNotice("Je bon is uitgelezen. Controleer de gegevens en sla ze op."); }
        catch (error) { setUploadStep(0); setNotice(`${errorMessage(error)} Je bon is bewaard. Je kunt later opnieuw uitlezen of de bedragen handmatig invullen.`); setSelected(error instanceof ExtractionError ? error.receipt : result.receipt); }
      }
    } catch (error) { setUploadStep(0); setNotice(errorMessage(error)); }
    finally { setUploading(false); setUploadStatus(""); }
  }
  const summary = data?.summary;
  const euro = summary?.currencies.find(item => item.currency === "EUR");
  const stale = loading || Boolean(error) || invalidDates;
  const receiptPage = stale ? undefined : data?.receipts;
  const filtered = Boolean(query || status || from || to || attention || undated);
  const emptyHeading = invalidDates ? "Controleer je periode" : loading ? "Bonnetjes ophalen…" : error ? "Bonnetjes niet beschikbaar" : filtered ? "Geen bonnetjes voor deze selectie" : "Nog geen bonnetjes";

  const filterAndExport = <div className="workspace-toolbar"><PeriodFilter from={from} to={to} onChange={(start, end) => { setFrom(start); setTo(end); setPage(1); }} /><button className="dash-button" title="Exporteer gecontroleerde bonnen in deze periode, inclusief CSV en originele bestanden. Zoek- en statusfilters gelden niet." disabled={!canExport} onClick={() => void exportReceipts()}><Download size={16} />{exporting ? "Export maken…" : "Exporteren"}</button></div>;

  return <>
    {view === "overview" && <OverviewActivity revision={revision + refresh} onOpen={({ receipt, reasons }) => { setSelectedReasons(reasons); setSelected(receipt); }} />}
    {view === "overview" && <details className="overview-details" onToggle={event => setFiguresOpen(event.currentTarget.open)}>
      <summary>Cijfers en export</summary>
      {figuresOpen && filterAndExport}
      {figuresOpen && invalidDates && <p className="admin-warning" role="alert">De einddatum moet op of na de begindatum liggen.</p>}
      {figuresOpen && error && <p className="admin-warning" role="alert">{error} <button onClick={reload}>Opnieuw proberen</button></p>}
      {figuresOpen && !stale && data && <>
        <section className="dash-stats overview-figures" aria-label="Administratiecijfers">
          <article className="dash-stat dash-stat-featured"><div className="dash-stat-top"><span>Uitgaven inclusief btw</span><span className="dash-icon"><Wallet size={20} /></span></div><strong className="dash-stat-value admin-money">{money(euro?.total_cents ?? 0)}</strong><div className="dash-stat-foot">Gecontroleerde bonnen · EUR</div></article>
          <article className="dash-stat"><div className="dash-stat-top"><span>Btw op je bonnen</span><span className="dash-icon mint"><ReceiptText size={20} /></span></div><strong className="dash-stat-value admin-money">{money(euro?.vat_cents ?? 0)}</strong><div className="dash-stat-foot">Vermelde btw · niet automatisch aftrekbaar</div></article>
          <article className="dash-stat"><div className="dash-stat-top"><span>Bonnetjes</span><span className="dash-icon lavender"><FileText size={20} /></span></div><strong className="dash-stat-value">{summary?.count}</strong><div className="dash-stat-foot">{summary?.confirmed ?? "—"} gecontroleerd in deze periode</div></article>
        </section>
        {summary?.currencies.filter(item => item.currency !== "EUR").map(item => <p className="admin-currency-note" key={item.currency}>{item.currency}: {money(item.total_cents, item.currency)} uitgaven · {money(item.vat_cents, item.currency)} btw.</p>)}
        {(from || to) && !!summary?.undated && <p className="admin-currency-note"><Link to="/dashboard/bonnetjes?undated=1">{summary.undated} {summary.undated === 1 ? "bon" : "bonnen"} zonder datum</Link></p>}
      </>}
      {figuresOpen && loading && !invalidDates && !error && <p className="dash-muted" role="status">Cijfers ophalen…</p>}
    </details>}
    {view === "receipts" && filterAndExport}
    {view !== "overview" && invalidDates && <p className="admin-warning" role="alert">De einddatum moet op of na de begindatum liggen.</p>}
    {view !== "overview" && error && <p className="admin-warning" role="alert">{error} <button onClick={reload}>Opnieuw proberen</button></p>}
    {view === "upload" && <section className="admin-upload dash-card" id="upload" onDragOver={e => { e.preventDefault(); setDragging(true); }} onDragLeave={e => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setDragging(false); }} onDrop={e => { e.preventDefault(); setDragging(false); if (!uploading) chooseFiles(e.dataTransfer.files); }} data-dragging={dragging}>
      <span className="admin-upload-icon"><Upload size={27} /></span><div><h2>{uploading ? "Je bonnetje wordt verwerkt" : "Upload je bonnen"}</h2><p>{uploading ? uploadStatus : `Sleep een of meer bonnen hierheen of kies bestanden. Maximaal ${BATCH_LIMIT} tegelijk.`}</p><span>JPG, PNG, WebP of PDF · maximaal {uploadLimitLabel} MB per bestand · één bon per bestand</span></div><button className="dash-button admin-primary" onClick={() => input.current?.click()} disabled={uploading}><Upload size={16} />{uploading ? "Bezig…" : "Bonnetjes kiezen"}</button><input className="admin-sr-only" type="file" multiple tabIndex={-1} ref={input} accept="image/jpeg,image/png,image/webp,application/pdf" aria-label="Bonnetjes kiezen" onChange={e => { const files = Array.from(e.target.files ?? []); e.target.value = ""; chooseFiles(files); }} />
      <button className="dash-button" onClick={() => camera.current?.click()} disabled={uploading}><Camera size={18} />Foto maken</button>
      <input className="admin-sr-only" type="file" tabIndex={-1} ref={camera} accept="image/jpeg,image/png,image/webp" capture="environment" aria-label="Foto van je bon maken" onChange={e => { const file = e.target.files?.[0]; e.target.value = ""; void upload(file); }} />
      <p className="admin-upload-privacy">Controleer de uitgelezen gegevens voordat je de bon opslaat.</p>
    </section>
    }
    {view === "upload" && <EmailInbox refresh={refresh} />}
    {view === "upload" && <BulkUpload files={bulk.files} nonce={bulk.nonce} uploadLimit={uploadLimit} uploadLimitLabel={uploadLimitLabel} onOpen={id => void openReceipt(id)} onChanged={reload} />}
    {view === "upload" && uploadStep > 0 && <ol className="upload-steps" aria-label="Uploadvoortgang" aria-live="polite">{["Bestand ontvangen", "Gegevens uitlezen", "Klaar voor controle"].map((label, index) => <li key={label} className={uploadStep > index + 1 || uploadStep === 3 ? "is-complete" : uploadStep === index + 1 ? "is-current" : ""}><span>{uploadStep > index + 1 || uploadStep === 3 ? "✓" : index + 1}</span>{index === 0 && uploadStep === 1 ? "Bestand versturen…" : label}</li>)}</ol>}
    <div ref={feedback} className="admin-feedback">
    {notice && <p className="admin-notice" role="status">{notice}</p>}
    <RuleOffers offers={offers} onDone={(offer, message) => { setOffers(current => current.filter(item => item !== offer)); setNotice(message); reload(); }} />
    </div>

    {view === "review" && <ReviewList revision={revision + refresh} onOpen={(receipt, reasons) => { setSelectedReasons(reasons); setSelected(receipt); }} onOpenId={id => { setSelectedReasons([]); void openReceipt(id); }} onApproved={(message, asked) => { setNotice(message); setOffers(asked); reload(); requestAnimationFrame(() => feedback.current?.scrollIntoView({ block: "start" })); }} />}
    {view === "receipts" && <QuarterPackage revision={revision + refresh} onDownloaded={reload} />}
    {view === "receipts" && <section className="dash-card admin-receipts" id="receipts"><div className="dash-section-heading"><div><h2>Bonnetjes</h2></div><span className="dash-tag">{receiptPage?.total ?? "—"} resultaten</span></div>
      <div className="admin-toolbar"><label className="admin-search"><Search size={16} /><input value={search} onChange={e => setSearch(e.target.value)} placeholder="Zoek leverancier of bestandsnaam…" aria-label="Bonnetjes zoeken" maxLength={255} /></label><label><span className="admin-sr-only">Status filteren</span><select aria-label="Status filteren" value={status} onChange={e => { setStatus(e.target.value); setPage(1); }}><option value="">Alle statussen</option>{Object.entries(statusLabels).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label></div>
      {(attention || undated) && <div className="active-filters">{attention && <button className="dash-button" onClick={() => { setAttention(false); setPage(1); }}>Nog controleren ×</button>}{undated && <button className="dash-button" onClick={() => { setUndated(false); setPage(1); }}>Zonder datum ×</button>}</div>}
      <div className="admin-table-wrap" aria-busy={loading} tabIndex={0} role="region" aria-label="Bonnetjes, horizontaal schuiven voor meer kolommen"><table className="admin-table"><thead><tr><th>Leverancier</th><th>Datum</th><th>Bedrag</th><th>Btw</th><th>Status</th><th><span className="admin-sr-only">Acties</span></th></tr></thead><tbody>
        {receiptPage?.data.map(receipt => <tr key={receipt.id}><td><button className="receipt-vendor-button" onClick={() => setSelected(receipt)}>{receipt.vendor || receipt.original_name}</button><span>#{receipt.id} · {receipt.category || "Nog geen categorie"}</span></td><td data-label="Datum">{receipt.receipt_date ? new Date(`${receipt.receipt_date.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL") : "—"}</td><td data-label="Totaal">{receipt.currency ? money(receipt.total_cents, receipt.currency) : "—"}</td><td data-label="Btw">{receipt.currency ? money(receipt.vat_cents, receipt.currency) : "—"}</td><td data-label="Status"><ReceiptStatus status={receipt.status} /></td><td><button className="admin-text-button" onClick={() => setSelected(receipt)}>{receipt.status === "confirmed" ? "Bekijken" : "Controleren"}</button></td></tr>)}
        {!receiptPage?.data.length && <tr><td colSpan={6}><div className="admin-empty"><ReceiptText size={30} /><h3>{emptyHeading}</h3>{receiptPage && (filtered ? <p>Pas je zoekopdracht of filters aan.</p> : <Link to="/dashboard/upload" className="admin-text-button">Upload je eerste bon</Link>)}</div></td></tr>}
      </tbody></table></div>
      <div className="admin-pagination"><span>{receiptPage ? `Pagina ${receiptPage.current_page} van ${receiptPage.last_page}` : ""}</span><div><button className="dash-button" aria-label="Vorige pagina" disabled={!receiptPage || page <= 1} onClick={() => setPage(value => value - 1)}><ChevronLeft size={16} /></button><button className="dash-button" aria-label="Volgende pagina" disabled={!receiptPage || page >= receiptPage.last_page} onClick={() => setPage(value => value + 1)}><ChevronRight size={16} /></button></div></div>
    </section>
    }
    {view === "receipts" && <ExportHistory revision={revision + refresh} />}
    {selected && <ReceiptEditor key={`${selected.id}-${selected.updated_at || selected.status}`} receipt={selected} reasons={selectedReasons} onClose={() => { setSelected(null); setSelectedReasons([]); }} onSaved={(message, asked = []) => { reload(); setNotice(message); setOffers(asked); }} onExtract={async receipt => { await extract(receipt); }} />}
  </>;
}
