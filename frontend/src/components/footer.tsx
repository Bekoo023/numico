import { Link } from "react-router-dom";
import { ArrowUpRight } from "lucide-react";
import { Brand } from "./header";
export default function Footer() {
  return <footer className="site-footer"><div className="container"><div className="footer-top"><div><Brand /></div><div className="footer-links"><strong>Numico</strong><Link to="/#features">Mogelijkheden</Link><Link to="/#how-it-works">Demo</Link><Link to="/pricing">Prijzen</Link><Link to="/privacy">Privacy</Link></div><div className="footer-links"><strong>Account</strong><Link to="/login">Inloggen</Link><Link to="/register">Account aanmaken <ArrowUpRight size={14} /></Link><Link to="/dashboard">Dashboard</Link></div></div><div className="footer-bottom"><span>© {new Date().getFullYear()} Numico</span></div></div></footer>;
}
