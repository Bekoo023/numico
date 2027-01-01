import { useEffect } from "react";
import { Outlet, useLocation } from "react-router-dom";
import Header from "./header";
import Footer from "./footer";
import ReceiptBackdrop from "./ReceiptBackdrop";
import { updateMetadata } from "../seo";
import { useReveal } from "./useReveal";

const accountPages = ["/login", "/register", "/wachtwoord-vergeten", "/wachtwoord-herstellen", "/weekmail-uit"];

export default function Layout() {
  const { pathname, hash } = useLocation();
  useEffect(() => {
    updateMetadata(pathname);
    if (pathname === "/dashboard" || pathname.startsWith("/dashboard/")) return;
    if (hash) document.getElementById(hash.slice(1))?.scrollIntoView();
    else window.scrollTo({ top: 0, behavior: "instant" });
  }, [pathname, hash]);
  useReveal(pathname);
  if (pathname === "/dashboard" || pathname.startsWith("/dashboard/")) return <Outlet />;
  return <div className="site-shell">{!import.meta.env.SSR && (pathname === "/" || accountPages.includes(pathname)) && <ReceiptBackdrop story={pathname === "/"} />}<a className="skip-link" href="#main-content">Naar de inhoud</a><Header /><main id="main-content"><Outlet /></main><Footer /></div>;
}
