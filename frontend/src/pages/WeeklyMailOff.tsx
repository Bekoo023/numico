import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import AuthIntro from "../components/AuthIntro";
import { API_BASE } from "../components/administration/api";

// Opened from the weekly mail. The POST runs here, because mail scanners open links with a plain GET.
export default function WeeklyMailOff() {
  const [params] = useSearchParams();
  const user = params.get("user") || "";
  const token = params.get("token") || "";
  const [attempt, setAttempt] = useState(0);
  const [done, setDone] = useState("");
  const [error, setError] = useState("");
  useEffect(() => {
    let active = true;
    setError("");
    void (async () => {
      try {
        const res = await fetch(`${API_BASE}/api/weekly-mail/unsubscribe`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ user, token }) });
        const data = await res.json().catch(() => null);
        if (!active) return;
        if (res.ok) setDone(data?.message || "De mails staan uit.");
        else setError(res.status === 403 || res.status === 422 ? "Deze link klopt niet. Log in en zet de mails uit bij Mijn account." : "Uitzetten is niet gelukt. Probeer het over een minuut opnieuw.");
      } catch { if (active) setError("Kon geen verbinding maken met de server. Probeer het opnieuw."); }
    })();
    return () => { active = false; };
  }, [user, token, attempt]);
  return <section className="auth-page container"><AuthIntro /><div className="auth-card"><h2>Mails van Numico</h2>
    <div className="auth-form">{error ? <><div className="auth-error" role="alert">{error}</div><button type="button" className="button" onClick={() => setAttempt(value => value + 1)}>Opnieuw proberen</button></>
      : <div className="auth-notice" role="status">{done || "De mails worden uitgezet…"}</div>}</div>
    <div className="auth-bottom"><Link to="/dashboard/account">Naar Mijn account</Link></div></div></section>;
}
