import type { Receipt, RuleOffer } from "./api";
import type { MatchResponse, Suggestion } from "./MatchSuggestions";
import type { MissingResponse, Payment } from "./MissingReceipts";
import type { Approval } from "./QuickApprove";
import type { ReviewReason, ReviewResponse } from "./ReviewList";

export type QuestionData = { review: ReviewResponse; matches: MatchResponse; missing: MissingResponse };
export type Question =
  | { kind: "rule"; key: string; offer: RuleOffer }
  | { kind: "ready"; key: string; receipt: Receipt; reasons: ReviewReason[]; approval: Approval }
  | { kind: "attention"; key: string; receipt: Receipt; reasons: ReviewReason[] }
  | { kind: "match"; key: string; options: Suggestion[] }
  | { kind: "missing"; key: string; payment: Payment };

/**
 * Everything Numico wants to know, quickest answers first. `done` holds what was answered since
 * the data was fetched: receipt:ID, linked:RECEIPT_ID, match:ID, payment:ID and name:COUNTERPARTY.
 */
export function buildQueue(data: QuestionData, offers: RuleOffer[], done: ReadonlySet<string>): Question[] {
  const items = data.review.groups.flatMap(group => group.items).filter(item => !done.has(`receipt:${item.receipt.id}`));
  const ready: Question[] = [], attention: Question[] = [];
  for (const { receipt, reasons, approval } of items) {
    const key = `receipt:${receipt.id}`;
    if (approval) ready.push({ kind: "ready", key, receipt, reasons, approval });
    else attention.push({ kind: "attention", key, receipt, reasons });
  }

  // A receipt that is still open is asked about first; approving it often links the payment as well.
  const open = new Set(items.map(item => item.receipt.id));
  const perReceipt = new Map<number, Suggestion[]>();
  for (const suggestion of data.matches.suggestions) {
    const id = suggestion.receipt.id;
    if (open.has(id) || done.has(`linked:${id}`) || done.has(`match:${suggestion.id}`) || done.has(`payment:${suggestion.transaction.id}`)) continue;
    perReceipt.set(id, [...(perReceipt.get(id) ?? []), suggestion]);
  }

  return [
    ...offers.map((offer): Question => ({ kind: "rule", key: `rule:${offer.vendor_name}`, offer })),
    ...ready,
    ...[...perReceipt].map(([id, options]): Question => ({ kind: "match", key: `match-receipt:${id}`, options })),
    ...attention,
    ...data.missing.items.filter(payment => !done.has(`payment:${payment.id}`) && !done.has(`name:${payment.counterparty_name}`))
      .map((payment): Question => ({ kind: "missing", key: `payment:${payment.id}`, payment })),
  ];
}
