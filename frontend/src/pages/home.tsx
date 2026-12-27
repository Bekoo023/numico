import { Link, Navigate, useLocation } from "react-router-dom";
import { ArrowRight, ArrowUpRight } from "lucide-react";
import ProductPreview from "../components/ProductPreview";

export default function Home() {
  const { hash, search } = useLocation();
  if (hash === "#how-it-works" || hash === "#features") {
    return <Navigate to={{ pathname: hash === "#how-it-works" ? "/demo" : "/mogelijkheden", search }} replace />;
  }

  return <section className="hero container">
    <div className="hero-copy">
      <h1>Je bonnen en uitgaven<br /><em>bij elkaar</em></h1>
      <p>Maak een foto van je bon. Numico leest hem uit, jij controleert de bedragen.</p>
      <div className="hero-actions">
        <Link to="/register" className="button">Account aanmaken <ArrowUpRight size={18} aria-hidden="true" /></Link>
        <Link to="/demo" className="text-link">Probeer de demo <ArrowRight size={17} aria-hidden="true" /></Link>
      </div>
    </div>
    <ProductPreview />
  </section>;
}
