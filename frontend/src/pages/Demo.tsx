import { Link } from "react-router-dom";
import { ArrowUpRight } from "lucide-react";
import ProductPreview from "../components/ProductPreview";

export default function Demo() {
  return <section className="section container public-subpage demo-page">
    <header className="public-page-heading">
      <h1>Probeer het met een bon</h1>
      <p>Lees de voorbeeldbon uit en bevestig hem. Je ziet meteen wat er bij je uitgaven komt.</p>
    </header>
    <ProductPreview interactive />
    <div className="demo-next"><Link className="button" to="/register">Account aanmaken <ArrowUpRight size={17} aria-hidden="true" /></Link></div>
  </section>;
}
