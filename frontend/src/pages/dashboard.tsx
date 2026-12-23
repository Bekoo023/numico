import { useEffect, useRef, useState } from "react";
import { Link, NavLink, Outlet, useLocation, useNavigate, useOutletContext } from "react-router-dom";
import { Building2, CalendarDays, CheckCheck, FileText, Landmark, LayoutDashboard, ListChecks, LogOut, Menu, MessageCircle, RefreshCw, UserRound, Upload, X } from "lucide-react";
import { useAuth } from "../context/AuthContext";
import Administration from "../components/administration/Administration";
import AdministrationChat from "../components/administration/AdministrationChat";
import { API_BASE } from "../components/administration/api";
import "./dashboard.css";
import "./dashboard-premium.css";
import "./dashboard-pages.css";
import "./workspace.css";
import AccountSettings from "../components/administration/AccountSettings";
import BankImport from "../components/administration/BankImport";
import Rules from "../components/administration/Rules";
import PeriodFilter from "../components/administration/PeriodFilter";
import VerificationNotice from "../components/administration/VerificationNotice";


type Profile = { id: number; voornaam: string; achternaam: string; email: string; email_verified_at?: string | null; bedrijfsnaam?: string | null; kvk_nummer?: string | null; aantal_werknemers?: number | null };
type DashboardContext = { updateProfile: (profile: Profile) => void; refresh: number; profile: Profile | null; name: string; email: string; loggingOut: boolean; signOut: () => Promise<void> };
const navigation = [
  { to: "/dashboard", label: "Overzicht", icon: LayoutDashboard },
  { to: "/dashboard/upload", label: "Uploaden", icon: Upload },
  { to: "/dashboard/controleren", label: "Controleren", icon: CheckCheck },
  { to: "/dashboard/bonnetjes", label: "Bonnetjes", icon: FileText },
  { to: "/dashboard/bank", label: "Bank", icon: Landmark },
  { to: "/dashboard/regels", label: "Regels", icon: ListChecks },
  { to: "/dashboard/assistent", label: "Assistent", icon: MessageCircle },
  { to: "/dashboard/account", label: "Mijn account", icon: UserRound },
];

export default function Dashboard() {
  const { user, apiFetch, logout, setUser } = useAuth();
  const navigate = useNavigate();
  const { pathname, hash } = useLocation();
  const [profile, setProfile] = useState<Profile | null>(null);
  const [refresh, setRefresh] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [loggingOut, setLoggingOut] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const main = useRef<HTMLElement>(null);
  const menuButton = useRef<HTMLButtonElement>(null);
  const title = navigation.find(item => item.to === pathname.replace(/\/$/, ""))?.label || "Pagina niet gevonden";

  useEffect(() => {
    setMenuOpen(false);
    main.current?.scrollTo(0, 0);
    main.current?.focus({ preventScroll: true });
    document.title = title + " | Numico";
  }, [pathname, title]);

  // Keep old bookmarks to dashboard sections working.
  useEffect(() => {
    const routes: Record<string, string> = { "#upload": "upload", "#receipts": "bonnetjes", "#assistant": "assistent", "#account": "account" };
    if (routes[hash]) navigate("/dashboard/" + routes[hash], { replace: true });
  }, [hash, navigate]);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true); setError("");
    void apiFetch(API_BASE + "/api/user", { signal: controller.signal }).then(async response => {
      if (response.status === 401) { logout(); navigate("/login", { replace: true }); return; }
      if (!response.ok) throw new Error("profile");
      const data = await response.json();
      if (!data.user || typeof data.user.id !== "number") throw new Error("profile");
      if (!controller.signal.aborted) { setProfile(data.user); setUser(data.user); }
    }).catch(() => { if (!controller.signal.aborted) setError("Accountgegevens niet beschikbaar."); })
      .finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [apiFetch, logout, navigate, setUser, refresh]);

  async function signOut() {
    if (loggingOut) return;
    setLoggingOut(true);
    // Local sign-out must also work when the server is slow or unavailable.
    logout();
    navigate("/login", { replace: true });
    try { await apiFetch(API_BASE + "/api/logout", { method: "POST", signal: AbortSignal.timeout(5000) }); }
    catch { /* The local session is already cleared. */ }
  }
  const name = [profile?.voornaam || user?.voornaam, profile?.achternaam || user?.achternaam].filter(Boolean).join(" ") || "Gebruiker";
  const email = profile?.email || user?.email || "";
  const initials = name.split(" ").map(part => part[0]).slice(0, 2).join("").toUpperCase();
  return <div className="dashboard-shell dashboard-premium dashboard-pages">
    <div className="dash-atmosphere" aria-hidden="true" />
    <a className="dash-skip" href="#dashboard-content">Naar inhoud</a>
    <header className="dash-mobile-header"><Link to="/" className="dash-brand">numico<span className="dash-brand-dot">.</span></Link><button ref={menuButton} className="dash-button" aria-label={menuOpen ? "Menu sluiten" : "Menu openen"} aria-expanded={menuOpen} aria-controls="dashboard-sidebar" onClick={() => setMenuOpen(!menuOpen)}>{menuOpen ? <X size={20} /> : <Menu size={20} />}</button></header>
    <aside id="dashboard-sidebar" className={"dash-sidebar" + (menuOpen ? " is-open" : "")} aria-label="Dashboard navigatie" onKeyDown={event => { if (event.key === "Escape") { setMenuOpen(false); menuButton.current?.focus(); } }}>
      <Link to="/" className="dash-brand"><span className="dash-brand-symbol">n<span>·</span></span>numico<span className="dash-brand-dot">.</span></Link>
      <div className="dash-sidebar-scroll" tabIndex={0} aria-label="Scrollbare navigatie">
        <div className="dash-workspace"><span className="dash-workspace-icon"><Building2 size={19} /></span><div><strong>{profile?.bedrijfsnaam || "Mijn werkruimte"}</strong><span>Administratie</span></div></div>
        <nav className="dash-nav" aria-label="Werkruimte">{navigation.map(({ to, label, icon: Icon }) => <NavLink key={to} to={to} end className={({ isActive }) => isActive ? "is-active" : ""} onClick={() => setMenuOpen(false)}><Icon size={19} />{label}</NavLink>)}</nav>
      </div>
      <div className="dash-sidebar-bottom"><div className="dash-sidebar-user"><span className="dash-avatar">{initials}</span><div><strong>{name}</strong><span>{email}</span></div></div><button className="dash-logout" disabled={loggingOut} onClick={() => void signOut()}><LogOut size={17} />{loggingOut ? "Uitloggen…" : "Uitloggen"}</button></div>
    </aside>
    <main className="dash-main" id="dashboard-content" tabIndex={-1} ref={main}>
      <header className="dash-topbar"><div><span className="dash-breadcrumb">Werkruimte</span><span className="dash-slash">/</span><strong>{title}</strong></div><span className="dash-date"><CalendarDays size={15} />{new Date().toLocaleDateString("nl-NL", { day: "numeric", month: "long", year: "numeric" })}</span></header>
      <div className="dash-content">
        <section className="dash-heading"><div><h1>{pathname.endsWith("/assistent") ? "Numico Assistent" : title}</h1><p>{pathname.endsWith("/assistent") ? "Stel een vraag over je administratie." : pathname.endsWith("/upload") ? "Van bon naar administratie, in een paar stappen." : pathname.endsWith("/account") ? "Je persoonlijke gegevens en bedrijfsprofiel." : pathname.endsWith("/bonnetjes") ? "Al je bonnen, netjes op één plek." : pathname.endsWith("/bank") ? "Je af- en bijschrijvingen, geïmporteerd van je bank." : pathname.endsWith("/regels") ? "Vaste categorieën per leverancier, die jij altijd nog bevestigt." : pathname.endsWith("/controleren") ? "Alleen de bonnen die nog aandacht vragen, met de reden erbij." : "Je administratie in één oogopslag."}</p></div><div className="dash-heading-actions">{!pathname.endsWith("/upload") && <Link to="/dashboard/upload" className="dash-button admin-primary"><Upload size={16} />Nieuwe bon</Link>}<button className="dash-button" onClick={() => setRefresh(value => value + 1)} disabled={loading} aria-label="Vernieuwen"><RefreshCw size={16} className={loading ? "dash-spin" : ""} /><span>Vernieuwen</span></button></div></section>
        {error && <p className="admin-warning" role="alert">{error} <button onClick={() => setRefresh(value => value + 1)}>Opnieuw proberen</button></p>}
        {profile && <VerificationNotice key={profile.email} verified={Boolean(profile.email_verified_at)} email={profile.email} />}
        <Outlet context={{ updateProfile: value => { setProfile(value); setUser(value); }, refresh, profile, name, email, loggingOut, signOut } satisfies DashboardContext} />
      </div>
    </main>
  </div>;
}

export function DashboardAdministration({ view }: { view: "overview" | "upload" | "receipts" | "review" }) {
  const { refresh } = useOutletContext<DashboardContext>();
  return <div className={"dash-page dash-page-" + view}><Administration key={view} refresh={refresh} view={view} /></div>;
}

export function DashboardBank() {
  const { refresh } = useOutletContext<DashboardContext>();
  return <div className="dash-page dash-page-bank"><BankImport refresh={refresh} /></div>;
}

export function DashboardRules() {
  const { refresh } = useOutletContext<DashboardContext>();
  return <div className="dash-page dash-page-rules"><Rules refresh={refresh} /></div>;
}

export function DashboardAssistant() {
  const { refresh } = useOutletContext<DashboardContext>();
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const invalid = Boolean(from && to && from > to);
  return <div className="dash-page dash-page-assistant">
    <div className="workspace-toolbar"><PeriodFilter from={from} to={to} onChange={(start, end) => { setFrom(start); setTo(end); }} /></div>
    {invalid && <p className="admin-warning" role="alert">Kies een einddatum op of na de begindatum.</p>}
    <AdministrationChat key={refresh} from={from} to={to} revision={0} invalidPeriod={invalid} />
  </div>;
}

export function DashboardAccount() {
  const { profile, updateProfile } = useOutletContext<DashboardContext>();
  return profile ? <AccountSettings profile={profile} onSaved={updateProfile} /> : <section className="dash-card"><p className="dash-muted">Accountgegevens worden opgehaald. Gebruik Vernieuwen als dit niet lukt.</p></section>;
}
