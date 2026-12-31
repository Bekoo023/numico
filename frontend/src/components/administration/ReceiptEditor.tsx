import { useEffect, useRef, useState } from "react";
import type { FormEvent } from "react";
import { Check, Download, RefreshCw, Undo2, X } from "lucide-react";
import { errorMessage, jsonRequest, statusLabels, toCents, useAdministrationApi } from "./api";
import type { Receipt, RuleOffer } from "./api";
import type { ReviewReason } from "./ReviewList";

const undoReasons = [["wrong_data", "De gegevens kloppen niet"], ["duplicate", "Deze bon is dubbel"], ["not_business", "Deze bon hoort niet in mijn administratie"], ["mistake", "Per ongeluk bevestigd"]];

export default function ReceiptEditor({ receipt, reasons = [], onClose, onSaved, onExtract }: { receipt: Receipt; reasons?: ReviewReason[]; onClose: () => void; onSaved: (notice: string, offers?: RuleOffer[]) => void; onExtract: (receipt: Receipt) => Promise<void> }) {
  const api = useAdministrationApi();
  const dialog = useRef<HTMLDialogElement>(null);
  const totalInput = useRef<HTMLInputElement>(null);
  const vatInput = useRef<HTMLInputElement>(null);
  const [originalForm] = useState(() => ({ vendor: receipt.vendor || "", receipt_date: receipt.receipt_date?.slice(0, 10) || "", currency: receipt.currency || "EUR", total: receipt.total_cents === null ? "" : (receipt.total_cents / 100).toFixed(2), vat: receipt.vat_cents === null ? "" : (receipt.vat_cents / 100).toFixed(2), category: receipt.rule_suggestion?.category || receipt.category || "", notes: receipt.notes || "" }));
  const rule = receipt.rule_suggestion;
  const [form, setForm] = useState(originalForm);
  const hasUnsavedChanges = JSON.stringify(form) !== JSON.stringify(originalForm);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [undoing, setUndoing] = useState(false);
  const [undoReason, setUndoReason] = useState("");
  const [checkAmounts, setCheckAmounts] = useState(false);
  const totalInvalid = checkAmounts && toCents(form.total) === null;
  const vatInvalid = checkAmounts && toCents(form.vat) === null;
  const [preview, setPreview] = useState<string | null>(null);
  const [previewError, setPreviewError] = useState("");
  const [previewAttempt, setPreviewAttempt] = useState(0);
  useEffect(() => { dialog.current?.showModal(); }, []);
  useEffect(() => {
    const controller = new AbortController();
    let url: string | null = null;
    void api(`/receipts/${receipt.id}/file`, { signal: controller.signal }).then(response => response.blob()).then(blob => {
      if (controller.signal.aborted) return;
      url = URL.createObjectURL(blob); setPreview(url);
    }).catch(error => { if (!controller.signal.aborted) setPreviewError(errorMessage(error)); });
    return () => { controller.abort(); if (url) URL.revokeObjectURL(url); };
  }, [api, receipt.id, previewAttempt]);
  async function save(event: FormEvent) {
    event.preventDefault();
    if (busy) return;
    const total = toCents(form.total), vat = toCents(form.vat);
    if (total === null || vat === null) {
      setCheckAmounts(true);
      setError("");
      (total === null ? totalInput : vatInput).current?.focus();
      return;
    }
    setBusy(true); setError("");
    try {
      const response = await api(`/receipts/${receipt.id}`, jsonRequest("PATCH", { vendor: form.vendor, receipt_date: form.receipt_date, currency: form.currency.toUpperCase(), total_cents: total, vat_cents: vat, category: form.category, notes: form.notes || null }));
      onSaved("Bon opgeslagen.", (await response.json()).rule_offers); onClose();
    } catch (error) { setError(errorMessage(error)); } finally { setBusy(false); }
  }
  async function undo() {
    if (busy || !undoReason) return;
    if (hasUnsavedChanges && !window.confirm("Je wijzigingen zijn nog niet opgeslagen en gaan verloren. Wil je de bon toch terugdraaien?")) return;
    setBusy(true); setError("");
    try {
      await api(`/receipts/${receipt.id}/undo`, jsonRequest("POST", { reason: undoReason }));
      onSaved("Bon teruggedraaid. Hij telt niet meer mee en staat weer bij je vragen op het overzicht."); onClose();
    } catch (error) { setError(errorMessage(error)); } finally { setBusy(false); }
  }
  function closeEditor() {
    if (busy) return;
    if (hasUnsavedChanges && !window.confirm("Je wijzigingen zijn nog niet opgeslagen. Wil je dit bonnetje toch sluiten?")) return;
    onClose();
  }
  async function retry() {
    if (busy) return;
    if (hasUnsavedChanges && !window.confirm("Je hebt wijzigingen die nog niet zijn opgeslagen. Opnieuw uitlezen kan die vervangen. Wil je doorgaan?")) return;
    setBusy(true); setError("");
    try { await onExtract(receipt); } catch (error) { setError(errorMessage(error)); } finally { setBusy(false); }
  }
  return <dialog ref={dialog} className="admin-dialog" onCancel={event => { event.preventDefault(); closeEditor(); }} aria-labelledby="receipt-title">
    <div className="admin-dialog-heading"><div><p className="dash-muted">Bon #{receipt.id} · {statusLabels[receipt.status]}</p><h2 id="receipt-title">Controleer je bonnetje</h2></div><button className="admin-icon-button" onClick={closeEditor} disabled={busy} aria-label="Sluiten"><X size={20} /></button></div>
    <div className="admin-editor-grid"><div className="admin-preview">
      {preview ? <>{receipt.mime === "application/pdf" ? <iframe src={preview} title="Originele bon" /> : <img src={preview} alt="Origineel geüpload bonnetje" />}<a className="dash-button" href={preview} download={receipt.original_name}><Download size={15} />Origineel downloaden</a></> : <div><p role="status">{previewError || "Origineel ophalen…"}</p>{previewError && <button type="button" className="dash-button" onClick={() => { setPreviewError(""); setPreviewAttempt(attempt => attempt + 1); }}><RefreshCw size={15} />Origineel opnieuw ophalen</button>}</div>}
    </div><form onSubmit={save} className="admin-form">
      <p className="dash-muted">Vergelijk de bedragen met het origineel. Pas na opslaan telt deze bon mee in je overzicht.</p>
      {reasons.filter(reason => !["failed", "ai_warning", "ready"].includes(reason.code)).map(reason => <p className="admin-notice" key={reason.code}><strong>{reason.label}.</strong> {reason.detail}</p>)}
      {receipt.extraction?.warnings?.map((warning, i) => <p className="admin-warning" key={i}>{warning}</p>)}
      {receipt.error && <p className="admin-warning">{receipt.error}</p>}
      {rule && <p className="admin-notice"><strong>Ingevuld door je regel.</strong> Je regel voor {rule.vendor_name} zette de categorie op {rule.category}{receipt.category && receipt.category !== rule.category ? ` (uitgelezen: ${receipt.category})` : ""}. Klopt het niet? Pas het gewoon aan.</p>}
      <label>Leverancier<input autoFocus required maxLength={255} value={form.vendor} onChange={e => setForm({ ...form, vendor: e.target.value })} /></label>
      <div className="admin-form-row"><label>Datum<input type="date" required min="1900-01-01" max="2100-12-31" value={form.receipt_date} onChange={e => setForm({ ...form, receipt_date: e.target.value })} /></label><label>Valuta<input required pattern="[A-Za-z]{3}" maxLength={3} value={form.currency} onChange={e => setForm({ ...form, currency: e.target.value.toUpperCase() })} /></label></div>
      <div className="admin-form-row"><div><label>Totaal inclusief btw<input ref={totalInput} required inputMode="decimal" aria-invalid={totalInvalid || undefined} aria-describedby={totalInvalid ? "receipt-total-error" : undefined} placeholder="0,00" value={form.total} onChange={e => setForm({ ...form, total: e.target.value })} /></label>{totalInvalid && <p id="receipt-total-error" className="admin-warning" role="alert">Vul een totaalbedrag in zoals 12,50.</p>}</div><div><label>Btw op de bon<input ref={vatInput} required inputMode="decimal" aria-invalid={vatInvalid || undefined} aria-describedby={vatInvalid ? "receipt-vat-error" : undefined} placeholder="0,00" value={form.vat} onChange={e => setForm({ ...form, vat: e.target.value })} /></label>{vatInvalid && <p id="receipt-vat-error" className="admin-warning" role="alert">Vul een btw-bedrag in zoals 2,17.</p>}</div></div>
      <label>Categorie<input required maxLength={255} list="receipt-categories" value={form.category} onChange={e => setForm({ ...form, category: e.target.value })} /><datalist id="receipt-categories">{["Kantoor", "Reiskosten", "Software", "Inkoop", "Horeca", "Overig"].map(value => <option key={value} value={value} />)}</datalist></label>
      <label>Notities<textarea rows={2} maxLength={4000} value={form.notes} onChange={e => setForm({ ...form, notes: e.target.value })} /></label>
      <p className="dash-muted">Btw op de bon is niet automatisch aftrekbare btw. Vul 0 alleen in als er werkelijk geen btw is vermeld of verschuldigd.</p>
      {error && <p className="admin-warning" role="alert">{error}</p>}
      {undoing && <div className="receipt-undo">
        <label>Waarom draai je deze bon terug?<select value={undoReason} onChange={e => setUndoReason(e.target.value)}><option value="">Kies een reden</option>{undoReasons.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
        <p className="dash-muted">De bon telt daarna niet meer mee tot je hem opnieuw bevestigt. De gegevens en het origineel blijven bewaard.</p>
        <div className="admin-form-actions"><button type="button" className="dash-button" disabled={busy} onClick={() => setUndoing(false)}>Annuleren</button><button type="button" className="dash-button" disabled={busy || !undoReason} onClick={() => void undo()}><Undo2 size={14} />Bon terugdraaien</button></div>
      </div>}
      <div className="admin-form-actions">{receipt.status === "confirmed" && !undoing && <button type="button" className="dash-button" disabled={busy} onClick={() => setUndoing(true)}><Undo2 size={14} />Terugdraaien</button>}{receipt.status !== "confirmed" && <button type="button" className="dash-button" disabled={busy} onClick={() => void retry()}><RefreshCw size={14} />Opnieuw uitlezen</button>}<button type="submit" className="dash-button admin-primary" disabled={busy}><Check size={15} />{busy ? "Bezig…" : "Controleren en opslaan"}</button></div>
    </form></div>
  </dialog>;
}
