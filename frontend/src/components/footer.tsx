import { Link } from "react-router-dom";
import { Brand } from "./header";

export default function Footer() {
  return <footer className="site-footer"><div className="container footer-inner">
    <Brand />
    <nav className="footer-links" aria-label="Voettekst">
      <Link to="/mogelijkheden">Mogelijkheden</Link><Link to="/prijzen">Prijzen</Link><Link to="/bonnetjes-scannen-zzp">Bonnetjes scannen</Link><Link to="/bonnen-digitaal-bewaren">Bonnen bewaren</Link><Link to="/bonnen-aanleveren-boekhouder">Voor je boekhouder</Link><Link to="/privacy">Privacy</Link><Link to="/login">Inloggen</Link>
    </nav>
    <span>© {new Date().getFullYear()} Numico</span>
  </div></footer>;
}
