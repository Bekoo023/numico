import { useState } from "react";
import { Pause, Play } from "lucide-react";
import { errorMessage, jsonRequest, useAdministrationApi } from "./api";

export type AutopilotState = {
  paused: boolean; available: boolean;
  measurement: { proposals: number; correct: number; corrected_fields: Record<string, number>; median_seconds: number | null };
};

const fieldLabels: Record<string, string> = { vendor: "leverancier", receipt_date: "datum", currency: "valuta", total_cents: "totaalbedrag", vat_cents: "btw", category: "categorie" };

function duration(seconds: number) {
  if (seconds < 90) return "ongeveer een minuut";
  if (seconds < 5400) return `${Math.round(seconds / 60)} minuten`;
  if (seconds < 172800) return `${Math.round(seconds / 3600)} uur`;
  return `${Math.round(seconds / 86400)} dagen`;
}

// One switch for all suggestions, next to how often Numico's proposals were right.
export default function AutopilotCard({ state, onChange }: { state: AutopilotState; onChange: (state: AutopilotState) => void }) {
  const api = useAdministrationApi();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const { proposals, correct, corrected_fields, median_seconds } = state.measurement;
  const corrected = Object.entries(corrected_fields).filter(([, count]) => count > 0).sort((a, b) => b[1] - a[1]);
  const off = state.paused || !state.available;

  async function toggle() {
    if (busy) return;
    setBusy(true); setError("");
    try { onChange(await (await api("/autopilot", jsonRequest("PUT", { paused: !state.paused }))).json()); }
    catch (error) { setError(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <section className="dash-card rules-intro" aria-label="Automatische voorstellen">
    <div className="dash-section-heading"><div><h2>Automatische voorstellen</h2><p className="dash-muted">{off
      ? "Je regels en de koppelvoorstellen staan uit. Bonnen uitlezen en zelf bevestigen werkt gewoon door."
      : "Numico vult categorieën in met je regels en stelt voor welke betaling bij een bon hoort. Jij beslist."}</p></div>
      <span className={off ? "rules-status" : "rules-status rules-on"} role="status">{off ? "Uit" : "Aan"}</span></div>
    {!state.available && <p className="admin-notice">Numico heeft de voorstellen tijdelijk voor iedereen uitgezet. Je regels blijven bewaard.</p>}
    <p className="dash-muted">{proposals
      ? `${correct} van ${proposals} uitgelezen bonnen klopten meteen.${corrected.length ? ` Aangepast: ${corrected.map(([field, count]) => `${fieldLabels[field] ?? field} (${count})`).join(", ")}.` : ""}${median_seconds === null ? "" : ` Van upload tot bevestigen duurt meestal ${duration(median_seconds)}.`}`
      : "Zodra je bonnen bevestigt, zie je hier hoe vaak het voorstel van Numico klopte."}</p>
    {error && <p className="admin-warning" role="alert">{error}</p>}
    {state.available && <div className="admin-form-actions"><button type="button" className="dash-button" disabled={busy} onClick={() => void toggle()}>{state.paused ? <Play size={14} /> : <Pause size={14} />}{busy ? "Bezig…" : state.paused ? "Voorstellen aanzetten" : "Alle voorstellen uitzetten"}</button></div>}
  </section>;
}
