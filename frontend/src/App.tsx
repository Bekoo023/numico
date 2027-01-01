import React, { lazy, Suspense } from "react";
import { BrowserRouter as Router, Routes, Route, Link, Navigate, useLocation } from "react-router-dom";
import { publicPages } from "./publicPages";
import Layout from "./components/layout";
import Register from "./pages/register";
import ProtectedRoute from "./pages/ProtectedRoute";
import Login from "./pages/login";
import ForgotPassword from "./pages/ForgotPassword";
import ResetPassword from "./pages/ResetPassword";
import WeeklyMailOff from "./pages/WeeklyMailOff";
import { API_BASE } from "./components/administration/api";

// A new deployment removes the old file names. Reload once to fetch the current ones.
const DashboardRoutes = lazy(() => import("./pages/DashboardRoutes").then(module => {
  sessionStorage.removeItem("dashboard-reload");
  return module;
}, error => {
  if (sessionStorage.getItem("dashboard-reload")) throw error;
  sessionStorage.setItem("dashboard-reload", "1");
  window.location.reload();
  return new Promise<never>(() => {});
}));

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
            {publicPages.map(({ path, Page }) => <Route key={path} path={path} element={<Page />} />)}
            <Route path="demo" element={<Navigate to="/mogelijkheden" replace />} />
            <Route path="pricing" element={<LegacyPricing />} />
            <Route path="register" element={<AccountPage><Register /></AccountPage>} />
            <Route path="login" element={<AccountPage><Login /></AccountPage>} />
            <Route path="wachtwoord-vergeten" element={<AccountPage><ForgotPassword /></AccountPage>} />
            <Route path="wachtwoord-herstellen" element={<AccountPage><ResetPassword /></AccountPage>} />
            <Route path="weekmail-uit" element={<AccountPage><WeeklyMailOff /></AccountPage>} />
            <Route path="*" element={<section className="section container page-heading"><h1>Pagina niet gevonden</h1><Link to="/" className="button">Terug naar de homepage</Link></section>} />
            <Route path="dashboard/*" element={<ProtectedRoute><Suspense fallback={<p className="page-loading" role="status">Dashboard laden</p>}><DashboardRoutes /></Suspense></ProtectedRoute>} />
          </Route>
        </Routes>
      </Router>
  );
};

export default App;
