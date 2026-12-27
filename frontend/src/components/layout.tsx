import { useEffect } from "react";
import { Outlet, useLocation } from "react-router-dom";
import Header from "./header";
import Footer from "./footer";
import "../premium.css";
import HomeAtmosphere from "./HomeAtmosphere";
export default function Layout() {
  const { pathname, hash } = useLocation();
  useEffect(() => {
    if (pathname === "/dashboard" || pathname.startsWith("/dashboard/")) return;
    const titles: Record<string, string> = {
      "/": "Bonnetjes en uitgaven",
      "/mogelijkheden": "Mogelijkheden", "/prijzen": "Prijzen", "/privacy": "Privacyverklaring", "/weekmail-uit": "Mails uitzetten",
      "/login": "Inloggen",
      "/register": "Account aanmaken",
      "/wachtwoord-vergeten": "Wachtwoord vergeten",
      "/wachtwoord-herstellen": "Nieuw wachtwoord",
    };
    document.title = `${titles[pathname] || "Pagina niet gevonden"} | Numico`;
    if (hash) document.getElementById(hash.slice(1))?.scrollIntoView();
    else window.scrollTo({ top: 0, behavior: "instant" });
  }, [pathname, hash]);
  if (pathname === "/dashboard" || pathname.startsWith("/dashboard/")) return <Outlet />;
  return <div className="site-shell premium-shell"><div className="ambient-background" aria-hidden="true">{pathname === "/" && <HomeAtmosphere />}</div><a className="skip-link" href="#main-content">Naar de inhoud</a><Header /><main id="main-content"><Outlet /></main><Footer /></div>;
}
