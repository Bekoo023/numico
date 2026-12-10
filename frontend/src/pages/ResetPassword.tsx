import { useState } from "react";
import type { FormEvent } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import { Check, Eye, EyeOff } from "lucide-react";
import AuthIntro from "../components/AuthIntro";
import { API_BASE, MIN_PASSWORD_LENGTH } from "../components/administration/api";
import { useAuth } from "../context/AuthContext";

export default function ResetPassword() {
  const [params] = useSearchParams();
  const token = params.get("token") || "";
  const email = params.get("email") || "";
  const [form, setForm] = useState({ password: "", password_confirmation: "" });
  const [visible, setVisible] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const navigate = useNavigate();
  const { logout } = useAuth();
  async function handleSubmit(event: FormEvent) {
    event.preventDefault();
    if (loading) return;
    if (form.password.length < MIN_PASSWORD_LENGTH) { setError(`Kies een wachtwoord van minimaal ${MIN_PASSWORD_LENGTH} tekens.`); return; }
    if (form.password !== form.password_confirmation) { setError("De wachtwoorden komen niet overeen."); return; }
    setLoading(true); setError(null);
    try {
      const res = await fetch(`${API_BASE}/api/reset-password`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ token, email, ...form }) });
      const data = await res.json().catch(() => null);
      if (res.status === 429) { setError("Te veel pogingen. Probeer het over een minuut opnieuw."); return; }
      if (!res.ok) { setError((data?.errors && Object.values(data.errors).flat().join(" ")) || data?.message || "Het wijzigen is niet gelukt. Vraag een nieuwe link aan."); return; }
      // The server has revoked every session; clear a stale local one too.
      logout();
      navigate("/login", { replace: true, state: { passwordReset: true } });
    } catch { setError("Kon geen verbinding maken met de server. Probeer het opnieuw."); }
    finally { setLoading(false); }
  }
  if (!token || !email) {
    return <section className="auth-page container"><AuthIntro /><div className="auth-card"><h2>Link onvolledig</h2><p>Deze herstellink mist gegevens. Open de link opnieuw vanuit je mail of vraag een nieuwe aan.</p><Link to="/wachtwoord-vergeten" className="button">Nieuwe link aanvragen</Link></div></section>;
  }
  return <section className="auth-page container"><AuthIntro /><div className="auth-card"><h2>Nieuw wachtwoord</h2><p>Kies een nieuw wachtwoord voor {email}. Je wordt daarna op al je apparaten uitgelogd.</p>
    <form onSubmit={handleSubmit} className="auth-form" aria-busy={loading}>
      {error && <div className="auth-error" role="alert">{error} {/verlopen|ongeldig/i.test(error) && <Link to="/wachtwoord-vergeten">Nieuwe link aanvragen</Link>}</div>}
      <div><label htmlFor="password">Nieuw wachtwoord · minimaal {MIN_PASSWORD_LENGTH} tekens</label><div className="password-field"><input id="password" name="password" type={visible ? "text" : "password"} autoComplete="new-password" required minLength={MIN_PASSWORD_LENGTH} maxLength={255} value={form.password} onChange={e => setForm({ ...form, password: e.target.value })} /><button type="button" aria-label={visible ? "Wachtwoord verbergen" : "Wachtwoord tonen"} aria-pressed={visible} onClick={() => setVisible(!visible)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></div>
      <label htmlFor="password_confirmation">Herhaal nieuw wachtwoord<input id="password_confirmation" name="password_confirmation" type={visible ? "text" : "password"} autoComplete="new-password" required minLength={MIN_PASSWORD_LENGTH} maxLength={255} value={form.password_confirmation} onChange={e => setForm({ ...form, password_confirmation: e.target.value })} /></label>
      <button type="submit" className="button" disabled={loading}>{loading ? "Opslaan…" : "Wachtwoord opslaan"}<Check size={17} /></button>
    </form>
    <div className="auth-bottom"><Link to="/login">Terug naar inloggen</Link></div></div></section>;
}
