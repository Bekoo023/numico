import { Link, Route, Routes } from "react-router-dom";
import Dashboard, { DashboardAccount, DashboardAdministration, DashboardAssistant, DashboardBank, DashboardRules } from "./dashboard";

/** Loaded on demand, so visitors of the public pages do not download the dashboard. */
export default function DashboardRoutes() {
  return <Routes>
    <Route element={<Dashboard />}>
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
  </Routes>;
}
