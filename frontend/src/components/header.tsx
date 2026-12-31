import { useState } from "react";
import { Link, NavLink, useNavigate } from "react-router-dom";
import { Menu, X } from "lucide-react";
import { useAuth } from "../context/AuthContext";
import { API_BASE, SIGNUPS_OPEN } from "./administration/api";

export function Brand() {
  return <Link to="/" className="brand" aria-label="Numico homepage">numico<span className="brand-dot" aria-hidden="true" /></Link>;
}

export default function Header() {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const { user, logout, apiFetch } = useAuth();
  const navigate = useNavigate();
  async function signOut() {
    setBusy(true);
    try { await apiFetch(`${API_BASE}/api/logout`, { method: "POST" }); }
    catch { /* Local sign-out remains available offline. */ }
    finally { logout(); setBusy(false); setOpen(false); navigate("/login"); }
  }
  return <header className="site-header"><div className="container header-inner"><Brand />
    <button className="menu-toggle" aria-label={open ? "Menu sluiten" : "Menu openen"} aria-expanded={open} aria-controls="site-navigation" onClick={() => setOpen(!open)}>{open ? <X /> : <Menu />}</button>
    <nav id="site-navigation" className={`site-nav ${open ? "is-open" : ""}`} aria-label="Hoofdnavigatie" onClick={() => setOpen(false)} onKeyDown={event => { if (event.key === "Escape") { setOpen(false); document.querySelector<HTMLButtonElement>(".menu-toggle")?.focus(); } }}>
      <NavLink to="/mogelijkheden" end>Mogelijkheden</NavLink><NavLink to="/prijzen" end>Prijzen</NavLink>
      {user ? <><Link to="/dashboard" className="button button-small">Mijn dashboard</Link><button className="nav-logout" disabled={busy} onClick={() => void signOut()}>Uitloggen</button></> : <><NavLink to="/login" end>Inloggen</NavLink>{SIGNUPS_OPEN && <NavLink to="/register" end className="button button-small">Account aanmaken</NavLink>}</>}
    </nav>
  </div></header>;
}
