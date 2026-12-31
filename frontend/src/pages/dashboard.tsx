import { useEffect, useRef, useState } from "react";
import { Link, NavLink, Outlet, useLocation, useNavigate, useOutletContext } from "react-router-dom";
import { CheckCheck, FileText, Landmark, LayoutDashboard, ListChecks, LogOut, Menu, MessageCircle, Plus, RefreshCw, Upload, X } from "lucide-react";
import { useAuth } from "../context/AuthContext";
import Administration from "../components/administration/Administration";
import AdministrationChat from "../components/administration/AdministrationChat";
import { Brand } from "../components/header";
import { API_BASE } from "../components/administration/api";
import "./dashboard.css";
import AccountSettings from "../components/administration/AccountSettings";
import BankImport from "../components/administration/BankImport";
import Rules from "../components/administration/Rules";
import VerificationNotice from "../components/administration/VerificationNotice";
import Welcome from "../components/administration/Welcome";
import DashboardHelp from "./DashboardHelp";

type Profile = { id: number; voornaam: string; achternaam: string; email: string; email_verified_at?: string | null; bedrijfsnaam?: string | null; kvk_nummer?: string | null };
type DashboardContext = { updateProfile: (profile: Profile) => void; refresh: number; profile: Profile | null; name: string; email: string; loggingOut: boolean; signOut: () => Promise<void> };
const navigation = [
  { to: "/dashboard", label: "Overzicht", icon: LayoutDashboard },
  { to: "/dashboard/upload", label: "Uploaden", icon: Upload },
  { to: "/dashboard/controleren", label: "Controleren", icon: CheckCheck },
  { to: "/dashboard/bonnetjes", label: "Bonnetjes", icon: FileText },
  { to: "/dashboard/bank", label: "Bank", icon: Landmark },
  { to: "/dashboard/regels", label: "Regels", icon: ListChecks },
  { to: "/dashboard/assistent", label: "Assistent", icon: MessageCircle },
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
  const isOverview = pathname.replace(/\/$/, "") === "/dashboard";
  const isAssistant = pathname.replace(/\/$/, "") === "/dashboard/assistent";
  const title = navigation.find(item => item.to === pathname.replace(/\/$/, ""))?.label || (pathname.replace(/\/$/, "") === "/dashboard/account" ? "Mijn account" : "Pagina niet gevonden");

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
  return <div className="dashboard-shell">
    <a className="dash-skip" href="#dashboard-content">Naar inhoud</a>
    <header className="dash-mobile-header"><Brand /><button ref={menuButton} className="dash-button" aria-label={menuOpen ? "Menu sluiten" : "Menu openen"} aria-expanded={menuOpen} aria-controls="dashboard-sidebar" onClick={() => setMenuOpen(!menuOpen)}>{menuOpen ? <X size={20} /> : <Menu size={20} />}</button></header>
    <aside id="dashboard-sidebar" className={"dash-sidebar" + (menuOpen ? " is-open" : "")} aria-label="Dashboard navigatie" onKeyDown={event => { if (event.key === "Escape") { setMenuOpen(false); menuButton.current?.focus(); } }}>
      <Brand />
      <nav className="dash-nav" aria-label="Werkruimte">{navigation.map(({ to, label, icon: Icon }) => <NavLink key={to} to={to} end className={({ isActive }) => isActive ? "is-active" : ""} onClick={() => setMenuOpen(false)}><Icon size={19} />{label}</NavLink>)}</nav>
      <div className="dash-account-row"><NavLink to="/dashboard/account" onClick={() => setMenuOpen(false)}><strong>{name}</strong><span>Mijn account</span></NavLink><button disabled={loggingOut} onClick={() => void signOut()} aria-label="Uitloggen" title="Uitloggen"><LogOut size={18} /></button></div>
    </aside>
    <main className="dash-main" id="dashboard-content" tabIndex={-1} ref={main}>
      <div className="dash-content">
        <header className={"dash-heading" + (isOverview ? " is-overview" : "")}><div className="dash-page-title"><h1>{title}</h1><DashboardHelp key={pathname} path={pathname.replace(/\/$/, "")} title={title} /></div><div className="dash-heading-actions">{!isAssistant && !/\/(upload|account)\/?$/.test(pathname) && <Link to="/dashboard/upload" className="dash-button admin-primary"><Plus size={17} /><span>Bon toevoegen</span></Link>}{!isOverview && <button className="dash-icon-button" onClick={() => setRefresh(value => value + 1)} disabled={loading} aria-label="Vernieuwen" title="Vernieuwen"><RefreshCw size={18} className={loading ? "dash-spin" : ""} /></button>}</div></header>
        {error && <p className="admin-warning" role="alert">{error} <button onClick={() => setRefresh(value => value + 1)}>Opnieuw proberen</button></p>}
        {profile && <VerificationNotice key={profile.email} verified={Boolean(profile.email_verified_at)} email={profile.email} />}
        <Outlet context={{ updateProfile: value => { setProfile(value); setUser(value); }, refresh, profile, name, email, loggingOut, signOut } satisfies DashboardContext} />
      </div>
    </main>
  </div>;
}

export function DashboardAdministration({ view }: { view: "overview" | "upload" | "receipts" | "review" }) {
  const { refresh, profile } = useOutletContext<DashboardContext>();
  return <div className={"dash-page dash-page-" + view}><Administration key={view} refresh={refresh} view={view} />{view === "overview" && profile && <Welcome key={profile.id} userId={profile.id} name={profile.voornaam} refresh={refresh} />}</div>;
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
  return <div className="dash-page dash-page-assistant">
    <AdministrationChat key={refresh} from={from} to={to} onPeriodChange={(start, end) => { setFrom(start); setTo(end); }} />
  </div>;
}

export function DashboardAccount() {
  const { profile, updateProfile } = useOutletContext<DashboardContext>();
  return profile ? <AccountSettings profile={profile} onSaved={updateProfile} /> : <section className="dash-card"><p className="dash-muted">Accountgegevens worden opgehaald. Gebruik Vernieuwen als dit niet lukt.</p></section>;
}
