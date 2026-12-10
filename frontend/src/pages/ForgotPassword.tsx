import { useState } from "react";
import type { FormEvent } from "react";
import { Link } from "react-router-dom";
import { ArrowRight } from "lucide-react";
import AuthIntro from "../components/AuthIntro";
import { API_BASE } from "../components/administration/api";

export default function ForgotPassword() {
  const [email, setEmail] = useState("");
  const [loading, setLoading] = useState(false);
  const [sent, setSent] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    if (loading) return;
    setLoading(true); setError(null);
    try {
      const res = await fetch(`${API_BASE}/api/forgot-password`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ email: email.trim().toLowerCase() }) });
      const data = await res.json().catch(() => null);
      if (res.status === 429) { setError("Te veel pogingen. Probeer het over een minuut opnieuw."); return; }
      if (!res.ok) { setError(data?.message || "Het versturen is niet gelukt. Probeer het opnieuw."); return; }
      setSent(data?.message || "Als dit e-mailadres bij ons bekend is, ontvang je een link.");
    } catch { setError("Kon geen verbinding maken met de server. Probeer het opnieuw."); }
    finally { setLoading(false); }
  }
  return <section className="auth-page container"><AuthIntro /><div className="auth-card"><h2>Wachtwoord vergeten</h2><p>Vul je e-mailadres in. We sturen je een link om een nieuw wachtwoord in te stellen.</p>
    {sent ? <div className="auth-form"><div className="auth-notice" role="status">{sent}</div><p className="auth-hint">Geen mail ontvangen? Kijk ook in je spam of probeer het over een paar minuten opnieuw.</p></div>
      : <form onSubmit={handleSubmit} className="auth-form" aria-busy={loading}>
        {error && <div className="auth-error" role="alert">{error}</div>}
        <label htmlFor="email">E-mailadres<input id="email" name="email" type="email" autoComplete="email" placeholder="jij@jouwbedrijf.nl" required maxLength={255} value={email} onChange={e => setEmail(e.target.value)} /></label>
        <button type="submit" className="button" disabled={loading}>{loading ? "Versturen…" : "Herstellink versturen"}<ArrowRight size={17} /></button>
      </form>}
    <div className="auth-bottom">Weet je het weer? <Link to="/login">Log in</Link></div></div></section>;
}
