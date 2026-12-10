import { statusLabels } from "./api";
import type { Receipt } from "./api";

export default function ReceiptStatus({ status }: { status: Receipt["status"] }) {
  return <span className={`admin-status ${status}`}><span aria-hidden="true">●</span> {statusLabels[status]}</span>;
}
