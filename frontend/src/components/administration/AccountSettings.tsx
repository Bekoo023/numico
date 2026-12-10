import { useState } from "react";
import { Building2, ShieldCheck, UserRound } from "lucide-react";
import { errorMessage, jsonRequest, useAdministrationApi } from "./api";

export type AccountProfile = { id: number; voornaam: string; achternaam: string; email: string; email_verified_at?: string | null; bedrijfsnaam?: string | null; kvk_nummer?: string | null; aantal_werknemers?: number | null };

export default function AccountSettings({ profile, onSaved }: { profile: AccountProfile; onSaved: (profile: AccountProfile) => void }) {
  const api = useAdministrationApi();
  const initial = { voornaam: profile.voornaam, achternaam: profile.achternaam, email: profile.email, bedrijfsnaam: profile.bedrijfsnaam || "", kvk_nummer: profile.kvk_nummer || "", aantal_werknemers: String(profile.aantal_werknemers ?? "") };
  const [form, setForm] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");
  const dirty = JSON.stringify(form) !== JSON.stringify(initial);
  const field = (key: keyof typeof form, label: string, type = "text", required = false) => <label>{label}<input type={type} required={required} maxLength={255} min={type === "number" ? 0 : undefined} max={type === "number" ? 2147483647 : undefined} pattern={key === "kvk_nummer" ? "[0-9]{8}" : undefined} value={form[key]} onChange={event => { setForm({ ...form, [key]: event.target.value }); setNotice(""); }} /></label>;
  return <form className="admin-form account-form" onSubmit={async event => {
    event.preventDefault(); if (busy || !dirty) return;
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await api("/user", jsonRequest("PATCH", { ...form, bedrijfsnaam: form.bedrijfsnaam || null, kvk_nummer: form.kvk_nummer || null, aantal_werknemers: form.aantal_werknemers === "" ? null : Number(form.aantal_werknemers) }));
      const result = await response.json(); onSaved(result.user); setForm({ ...form, email: result.user.email }); setNotice(result.message || "Je gegevens zijn opgeslagen.");
    } catch (error) { setError(errorMessage(error)); } finally { setBusy(false); }
  }}><fieldset disabled={busy} className="account-sections">
    <section className="dash-card"><div className="account-section-title"><UserRound size={20} /><h2>Persoonlijke gegevens</h2></div><div className="account-fields"><div className="admin-form-row">{field("voornaam", "Voornaam", "text", true)}{field("achternaam", "Achternaam", "text", true)}</div>{field("email", "E-mailadres", "email", true)}</div></section>
    <section className="dash-card"><div className="account-section-title"><Building2 size={20} /><h2>Bedrijfsgegevens</h2></div><div className="account-fields">{field("bedrijfsnaam", "Bedrijfsnaam")}<div className="admin-form-row">{field("kvk_nummer", "KVK-nummer")}{field("aantal_werknemers", "Aantal werknemers", "number")}</div></div></section>
    <section className="dash-card"><div className="account-section-title"><ShieldCheck size={20} /><h2>Beveiliging</h2></div><p>Je gegevens zijn gekoppeld aan je ingelogde account. Gebruik je een gedeeld apparaat? Log uit via het navigatiemenu.</p></section>
    <section className="dash-card"><h2>Accountacties</h2><p>Sla je wijzigingen op om je profiel bij te werken.</p><div className="account-actions"><button className="dash-button admin-primary" disabled={busy || !dirty}>{busy ? "Opslaan…" : "Wijzigingen opslaan"}</button><button type="button" className="dash-button" disabled={busy || !dirty} onClick={() => { setForm(initial); setError(""); setNotice(""); }}>Herstellen</button></div></section>
  </fieldset>{error && <p className="admin-warning" role="alert">{error}</p>}{notice && <p className="admin-notice" role="status">{notice}</p>}</form>;
}
