import { useEffect, useRef, useState } from "react";
import type { FormEvent } from "react";
import { Pause, Play, Plus, Sparkles } from "lucide-react";
import AutopilotCard from "./AutopilotCard";
import type { AutopilotState } from "./AutopilotCard";
import { errorMessage, jsonRequest, money, toCents, useAdministrationApi } from "./api";

type Measurement = { decisions: number; accepted: number; streak: number };
type Rule = {
  id: number; vendor_name: string; category: string; max_cents: number | null; version: number; active: boolean;
  measurement: { decisions: number; accepted: number; current_version: Measurement; last_decision_at: string | null };
};
type Candidate = { vendor_name: string; vendor_key: string; category: string; receipts: number; max_seen_cents: number | null };
type RulesResponse = { rules: Rule[]; revoked_count: number; candidates: Candidate[]; measurement: { decisions: number; accepted: number } };

const CATEGORIES = ["Kantoor", "Reiskosten", "Software", "Inkoop", "Horeca", "Overig"];
const emptyForm = { vendor_name: "", category: "", max: "" };
const euros = (cents: number | null) => cents === null ? "" : (cents / 100).toFixed(2).replace(".", ",");
// Suggest a maximum a little above the highest amount seen, in whole euros.
const roomyMax = (cents: number | null) => cents === null ? "" : String(Math.ceil(cents * 1.2 / 100));

// Vendor rules only fill in a suggestion; the user still checks and confirms every receipt.
export default function Rules({ refresh }: { refresh: number }) {
  const api = useAdministrationApi();
  const [data, setData] = useState<RulesResponse | null>(null);
  const [autopilot, setAutopilot] = useState<AutopilotState | null>(null);
  const [revision, setRevision] = useState(0);
  const [loadError, setLoadError] = useState("");
  const [form, setForm] = useState(emptyForm);
  const [editing, setEditing] = useState<number | null>(null);
  const [edit, setEdit] = useState({ category: "", max: "" });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const vendorInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    const controller = new AbortController();
    void Promise.all(["/rules", "/autopilot"].map(path => api(path, { signal: controller.signal }).then(response => response.json())))
      .then(([rules, state]) => { if (!controller.signal.aborted) { setData(rules); setAutopilot(state); setLoadError(""); } })
      .catch(error => { if (!controller.signal.aborted) setLoadError(errorMessage(error)); });
    return () => controller.abort();
  }, [api, refresh, revision]);

  function maxCents(value: string): number | null | undefined {
    if (!value.trim()) return null;
    const cents = toCents(value);
    return cents !== null && cents > 0 ? cents : undefined;
  }

  async function run(action: () => Promise<unknown>, success: string) {
    if (busy) return;
    setBusy(true); setError(""); setNotice("");
    try { await action(); setNotice(success); return true; }
    catch (error) { setError(errorMessage(error)); return false; }
    finally { setBusy(false); setRevision(value => value + 1); }
  }

  async function create(event: FormEvent) {
    event.preventDefault();
    const max = maxCents(form.max);
    if (max === undefined) { setError("Vul een maximumbedrag in zoals 100 of 49,95, of laat het leeg."); return; }
    const done = await run(() => api("/rules", jsonRequest("POST", { vendor_name: form.vendor_name, category: form.category, max_cents: max })), `Regel gemaakt: ${form.vendor_name} → ${form.category}.`);
    if (done) setForm(emptyForm);
  }

  async function saveEdit(rule: Rule) {
    const max = maxCents(edit.max);
    if (max === undefined) { setError("Vul een maximumbedrag in zoals 100 of 49,95, of laat het leeg."); return; }
    if (await run(() => api(`/rules/${rule.id}`, jsonRequest("PATCH", { category: edit.category, max_cents: max })), `Regel voor ${rule.vendor_name} aangepast. De meting begint opnieuw.`)) setEditing(null);
  }

  function takeCandidate(candidate: Candidate) {
    setForm({ vendor_name: candidate.vendor_name, category: candidate.category, max: roomyMax(candidate.max_seen_cents) });
    setNotice(""); setError("");
    vendorInput.current?.focus();
  }

  function revoke(rule: Rule) {
    if (!window.confirm(`De regel voor ${rule.vendor_name} intrekken? Hij doet daarna geen voorstellen meer. Eerdere keuzes blijven bewaard.`)) return;
    void run(() => api(`/rules/${rule.id}/revoke`, { method: "POST" }), `Regel voor ${rule.vendor_name} ingetrokken.`);
  }

  const total = data?.measurement;
  const off = Boolean(autopilot && (autopilot.paused || !autopilot.available));
  return <>
    {autopilot && <AutopilotCard state={autopilot} onChange={setAutopilot} />}
    <section className="dash-card rules-intro">
      <div className="dash-section-heading"><div><h2>Regels per leverancier</h2><p className="dash-muted">Een regel vult de categorie alvast in voor nieuwe bonnen van een leverancier. Je controleert en bevestigt zelf; Numico bevestigt niets automatisch.</p></div>
        {total && <span className="dash-tag">{total.decisions ? `${total.accepted} van ${total.decisions} voorstellen klopten` : "Nog geen voorstellen beoordeeld"}</span>}</div>
      <form className="admin-form rules-form" onSubmit={create}>
        <div className="rules-form-fields">
          <label>Leverancier<input ref={vendorInput} required maxLength={255} placeholder="Bijvoorbeeld Bol.com" value={form.vendor_name} onChange={e => setForm({ ...form, vendor_name: e.target.value })} /></label>
          <label>Categorie<input required maxLength={255} list="rule-categories" value={form.category} onChange={e => setForm({ ...form, category: e.target.value })} /></label>
          <label>Tot maximaal (€, optioneel)<input inputMode="decimal" placeholder="Geen maximum" value={form.max} onChange={e => setForm({ ...form, max: e.target.value })} /></label>
        </div>
        <datalist id="rule-categories">{CATEGORIES.map(value => <option key={value} value={value} />)}</datalist>
        <div className="admin-form-actions"><button type="submit" className="dash-button admin-primary" disabled={busy}><Plus size={15} />Regel maken</button></div>
      </form>
      {error && <p className="admin-warning" role="alert">{error}</p>}
      {notice && <p className="admin-notice" role="status">{notice}</p>}
    </section>

    {loadError && <p className="admin-warning" role="alert">{loadError}</p>}

    {!!data?.candidates.length && <section className="dash-card rules-candidates" aria-label="Voorgestelde regels">
      <div className="dash-section-heading"><div><h2><Sparkles size={17} aria-hidden="true" /> Voorgesteld uit je bonnen</h2><p className="dash-muted">Deze leveranciers kregen de laatste keren steeds dezelfde categorie. Neem een voorstel over, controleer het en maak de regel.</p></div></div>
      <ul className="bulk-upload-list">{data.candidates.map(candidate => <li key={candidate.vendor_key}>
        <span className="bulk-upload-name"><strong>{candidate.vendor_name}</strong> → {candidate.category}<span className="review-meta">{candidate.receipts} bonnen op rij{candidate.max_seen_cents !== null && ` · hoogste bedrag ${money(candidate.max_seen_cents)}`}</span></span>
        <span className="bulk-upload-actions"><button className="dash-button" onClick={() => takeCandidate(candidate)}>Overnemen</button></span>
      </li>)}</ul>
    </section>}

    <section className="dash-card admin-receipts" aria-label="Je regels">
      <div className="dash-section-heading"><div><h2>Je regels</h2>{!!data?.revoked_count && <p className="dash-muted">{data.revoked_count} ingetrokken {data.revoked_count === 1 ? "regel" : "regels"} bewaard voor de geschiedenis.</p>}</div><span className="dash-tag">{data?.rules.length ?? 0}</span></div>
      {!data ? !loadError && <p className="dash-muted" role="status">Regels ophalen…</p>
        : !data.rules.length ? <p className="dash-muted">Je hebt nog geen regels. Maak er hierboven een, of neem een voorstel over.</p>
        : <div className="admin-table-wrap"><table className="admin-table rules-table"><thead><tr><th>Leverancier</th><th>Categorie</th><th>Maximum</th><th>Status</th><th>Meting</th><th><span className="admin-sr-only">Acties</span></th></tr></thead><tbody>
          {data.rules.map(rule => <tr key={rule.id}>
            <td data-label="Leverancier"><strong>{rule.vendor_name}</strong><span className="review-meta">Versie {rule.version}</span></td>
            {editing === rule.id ? <>
              <td data-label="Categorie"><input className="rules-inline" required maxLength={255} list="rule-categories" aria-label="Categorie" value={edit.category} onChange={e => setEdit({ ...edit, category: e.target.value })} /></td>
              <td data-label="Maximum"><input className="rules-inline" inputMode="decimal" aria-label="Maximum in euro" placeholder="Geen" value={edit.max} onChange={e => setEdit({ ...edit, max: e.target.value })} /></td>
            </> : <>
              <td data-label="Categorie">{rule.category}</td>
              <td data-label="Maximum">{rule.max_cents === null ? "Geen" : money(rule.max_cents)}</td>
            </>}
            <td data-label="Status"><span className={rule.active && !off ? "rules-status rules-on" : "rules-status"}>{!rule.active ? "Gepauzeerd" : off ? "Uit" : "Actief"}</span></td>
            <td data-label="Meting">{rule.measurement.decisions ? <>{rule.measurement.accepted} van {rule.measurement.decisions} juist<span className="review-meta">Deze versie: {rule.measurement.current_version.streak} op rij goed</span></> : <span className="dash-muted">Nog geen keuzes</span>}</td>
            <td data-label="Acties"><span className="rules-actions">
              {editing === rule.id ? <>
                <button className="dash-button admin-primary" disabled={busy || !edit.category.trim()} onClick={() => void saveEdit(rule)}>Opslaan</button>
                <button className="admin-text-button" disabled={busy} onClick={() => setEditing(null)}>Annuleren</button>
              </> : <>
                {rule.active
                  ? <button className="dash-button" disabled={busy} onClick={() => void run(() => api(`/rules/${rule.id}/pause`, { method: "POST" }), `Regel voor ${rule.vendor_name} gepauzeerd.`)}><Pause size={14} />Pauzeren</button>
                  : <button className="dash-button" disabled={busy} onClick={() => void run(() => api(`/rules/${rule.id}/resume`, { method: "POST" }), `Regel voor ${rule.vendor_name} staat weer aan.`)}><Play size={14} />Hervatten</button>}
                <button className="admin-text-button" disabled={busy} onClick={() => { setEditing(rule.id); setEdit({ category: rule.category, max: euros(rule.max_cents) }); }}>Wijzigen</button>
                <button className="admin-text-button" disabled={busy} onClick={() => revoke(rule)}>Intrekken</button>
              </>}
            </span></td>
          </tr>)}
        </tbody></table></div>}
    </section>
  </>;
}
