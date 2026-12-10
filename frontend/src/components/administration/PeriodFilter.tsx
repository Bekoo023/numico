import { CalendarDays } from "lucide-react";

export default function PeriodFilter({ from, to, onChange }: { from: string; to: string; onChange: (from: string, to: string) => void }) {
  const today = new Date();
  const date = (year: number, month: number, day: number) => {
    const value = new Date(year, month, day);
    return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, "0")}-${String(value.getDate()).padStart(2, "0")}`;
  };
  const y = today.getFullYear(), m = today.getMonth();
  const presets = [
    { label: "Alle periodes", from: "", to: "" },
    { label: "Deze maand", from: date(y, m, 1), to: date(y, m + 1, 0) },
    { label: "Vorige maand", from: date(y, m - 1, 1), to: date(y, m, 0) },
    { label: "Dit kwartaal", from: date(y, Math.floor(m / 3) * 3, 1), to: date(y, Math.floor(m / 3) * 3 + 3, 0) },
  ];
  const current = presets.findIndex(preset => preset.from === from && preset.to === to);
  return <div className="period-filter">
    <CalendarDays size={16} aria-hidden="true" />
    <select aria-label="Periode" value={current < 0 ? "custom" : String(current)} onChange={event => {
      if (event.target.value === "custom") { onChange(from || date(y, m, 1), ""); return; }
      const preset = presets[Number(event.target.value)]; onChange(preset.from, preset.to);
    }}>{presets.map((preset, index) => <option key={preset.label} value={index}>{preset.label}</option>)}<option value="custom">Aangepaste periode</option></select>
    <details className="period-custom" open={current < 0 || undefined}><summary>Datums aanpassen</summary><div className="admin-period-fields"><label>Van<input type="date" value={from} onChange={event => onChange(event.target.value, to)} /></label><label>Tot en met<input type="date" min={from || undefined} value={to} onChange={event => onChange(from, event.target.value)} /></label></div></details>
  </div>;
}
