import { useRef, useState } from "react";
import type { FormEvent } from "react";
import { Link } from "react-router-dom";
import { ArrowRight } from "lucide-react";
import { API_BASE } from "../components/administration/api";

export default function ForgotPassword() {
  const [email, setEmail] = useState("");
  const [loading, setLoading] = useState(false);
  const [sent, setSent] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const focusEmail = useRef(false);

  function editEmail() {
    focusEmail.current = true;
    setSent(null);
  }
  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    if (loading) return;
    setLoading(true); setError(null);
    const address = email.trim().toLowerCase();
    try {
      const res = await fetch(`${API_BASE}/api/forgot-password`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ email: address }) });
      const data = await res.json().catch(() => null);
      if (res.status === 429) { setError("Te veel pogingen. Probeer het over een minuut opnieuw."); return; }
      if (!res.ok) { setError(data?.message || "Het versturen is niet gelukt. Probeer het opnieuw."); return; }
      setSent(address);
    } catch { setError("Kon geen verbinding maken met de server. Probeer het opnieuw."); }
    finally { setLoading(false); }
  }
  return <section className="auth-page container"><div className="auth-card"><h1>Wachtwoord vergeten</h1>
    {sent ? <div className="auth-form">
        <div className="auth-notice reset-request-notice" role="status">Als <strong>{sent}</strong> bij ons bekend is, ontvang je een herstellink.</div>
        <p className="auth-hint">Geen mail? Kijk ook bij spam.</p>
        <button type="button" className="button button-secondary" onClick={editEmail}>E-mailadres wijzigen</button>
      </div>
      : <form onSubmit={handleSubmit} className="auth-form" aria-busy={loading}>
        {error && <div className="auth-error" role="alert">{error}</div>}
        <label htmlFor="email">E-mailadres<input id="email" name="email" type="email" autoComplete="email" placeholder="jij@jouwbedrijf.nl" required maxLength={255} ref={node => {
          if (node && focusEmail.current) { focusEmail.current = false; node.focus(); }
        }} value={email} onChange={e => setEmail(e.target.value)} /></label>
        <button type="submit" className="button" disabled={loading}>{loading ? "Versturen…" : "Herstellink versturen"}<ArrowRight size={17} /></button>
      </form>}
    <div className="auth-bottom">Weet je het weer? <Link to="/login">Log in</Link></div></div></section>;
}
