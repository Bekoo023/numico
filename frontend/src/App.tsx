import React from "react";
import { BrowserRouter as Router, Routes, Route, Link, Navigate, useLocation } from "react-router-dom";
import Home from "./pages/home";
import Demo from "./pages/Demo";
import Features from "./pages/Features";
import Pricing from "./pages/pricing";
import Privacy from "./pages/Privacy";
import Layout from "./components/layout";
import Register from "./pages/register";
import Dashboard, { DashboardAccount, DashboardAdministration, DashboardAssistant, DashboardBank, DashboardRules } from "./pages/dashboard";
import ProtectedRoute from "./pages/ProtectedRoute";
import Login from "./pages/login";
import ForgotPassword from "./pages/ForgotPassword";
import ResetPassword from "./pages/ResetPassword";
import WeeklyMailOff from "./pages/WeeklyMailOff";
import { API_BASE } from "./components/administration/api";

function AccountPage({ children }: { children: React.ReactNode }) {
  // Without a configured API, the static deployment cannot handle account requests.
  if (API_BASE) return children;

  return (
    <section className="section container page-heading">
      <h1>Accountfuncties tijdelijk niet beschikbaar</h1>
      <p>Je kunt nu nog niet inloggen, een account aanmaken of je wachtwoord herstellen.</p>
      <Link to="/" className="button">Terug naar de homepage</Link>
    </section>
  );
}

function LegacyPricing() {
  const { search, hash } = useLocation();
  return <Navigate to={{ pathname: "/prijzen", search, hash }} replace />;
}

const App: React.FC = () => {
  return (
      <Router>
        <Routes>
          <Route path="/" element={<Layout />}>
            <Route index element={<Home />} />
            <Route path="mogelijkheden" element={<Features />} />
            <Route path="demo" element={<Demo />} />
            <Route path="prijzen" element={<Pricing />} />
            <Route path="pricing" element={<LegacyPricing />} />
            <Route path="privacy" element={<Privacy />} />
            <Route path="register" element={<AccountPage><Register /></AccountPage>} />
            <Route path="login" element={<AccountPage><Login /></AccountPage>} />
            <Route path="wachtwoord-vergeten" element={<AccountPage><ForgotPassword /></AccountPage>} />
            <Route path="wachtwoord-herstellen" element={<AccountPage><ResetPassword /></AccountPage>} />
            <Route path="weekmail-uit" element={<AccountPage><WeeklyMailOff /></AccountPage>} />
            <Route path="*" element={<section className="section container page-heading"><h1>Pagina niet gevonden</h1><Link to="/" className="button">Terug naar de homepage</Link></section>} />
            <Route
              path="dashboard"
              element={
                <ProtectedRoute>
                  <Dashboard />
                </ProtectedRoute>
              }
            >
              <Route index element={<DashboardAdministration view="overview" />} />
              <Route path="upload" element={<DashboardAdministration view="upload" />} />
              <Route path="controleren" element={<DashboardAdministration view="review" />} />
              <Route path="bonnetjes" element={<DashboardAdministration view="receipts" />} />
              <Route path="bank" element={<DashboardBank />} />
              <Route path="regels" element={<DashboardRules />} />
              <Route path="assistent" element={<DashboardAssistant />} />
              <Route path="account" element={<DashboardAccount />} />
              <Route path="*" element={<section className="dash-card dash-page"><h2>Pagina niet gevonden</h2><Link to="/dashboard" className="dash-button">Naar overzicht</Link></section>} />
            </Route>
          </Route>
        </Routes>
      </Router>
  );
};

export default App;
