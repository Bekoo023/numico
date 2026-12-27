import { Link, Navigate, useLocation } from "react-router-dom";
import { ArrowRight, ArrowUpRight, FolderDown } from "lucide-react";
import ProductPreview from "../components/ProductPreview";

export default function Home() {
  const { hash, search } = useLocation();
  if (hash === "#how-it-works" || hash === "#features") {
    return <Navigate to={{ pathname: "/mogelijkheden", search }} replace />;
  }

  return <>
    <section className="hero container">
      <div className="hero-copy">
        <h1>Je bonnen en uitgaven<br /><em>bij elkaar</em></h1>
        <p>Maak een foto van je bon. Numico leest hem uit, jij controleert de bedragen.</p>
        <div className="hero-actions">
          <Link to="/register" className="button">Account aanmaken <ArrowUpRight size={18} aria-hidden="true" /></Link>
        </div>
      </div>
      <ProductPreview />
    </section>

    <div className="container home-workflow">
      <section className="home-review" aria-labelledby="home-review-title">
        <div>
          <h2 id="home-review-title">Zie wat nog openstaat</h2>
          <p>Open vanuit je overzicht meteen de eerste bon die je moet controleren.</p>
        </div>
        <figure className="home-review-preview">
          <figcaption>Voorbeeld uit je overzicht</figcaption>
          <div className="home-review-panel">
            <strong>Nog doen</strong>
            <div className="home-review-actions">
              <span>2 bonnen controleren <ArrowRight size={16} aria-hidden="true" /></span>
              <span>Bekijk alle</span>
            </div>
          </div>
        </figure>
      </section>

      <section className="home-export" aria-labelledby="home-export-title">
        <div className="home-export-icon"><FolderDown size={25} aria-hidden="true" /></div>
        <div>
          <h2 id="home-export-title">Voor je boekhouder</h2>
          <p>Download één ZIP per kwartaal met je gecontroleerde bonnen en een btw-overzicht.</p>
        </div>
        <Link to="/mogelijkheden" className="text-link">Bekijk de mogelijkheden <ArrowRight size={17} aria-hidden="true" /></Link>
      </section>
    </div>
  </>;
}
