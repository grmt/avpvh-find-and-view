export interface MeiliHit {
  id: string;
  type: 'photo' | 'find' | 'scan' | 'spreadsheet' | 'post' | 'page' | 'document';
  title: string;
  text: string;
  collection: string;
  url: string;
  source_url?: string | null;
  thumb_url: string;
  tags: string[];
  date: string | null;
  page_number: number | null;
  text_format?: 'md' | 'text' | null;
  has_image?: boolean;
  _snippetResult?: { text?: { value: string } };
  _formatted?: { text?: string };
}

export interface SearchConfig {
  meiliUrl: string;
  meiliKey: string;
  searchProxy?: { url: string; nonce: string; indexes: string[]; group: string; scopeNonce: string } | null;
}

export interface FavConfig extends SearchConfig {
  uid: string;
  meiliUrl: string;
  meiliKey: string;
  mediaIndex: string;
  contentIndex: string;
  // The index can filter on word parts in long texts (the parts field).
  wordParts: boolean;
  // The indexes can filter and sort on year (the year range, "Nieuwste eerst").
  years: boolean;
  perPage: number;
  snippetLen: number;
  showMedia: boolean;
  showContent: boolean;
  browseMode: boolean;
  browseRootLabel: string;
  placeholder: string;
  // Whether this visitor may edit scan page text via the lightbox's Edit
  // button. The real gate is the REST endpoint's own permission check —
  // this only controls whether the button is shown at all.
  canEdit: boolean;
  restRoot: string;
  editNonce: string;
}

// Pages of a PDF share the PDF's URL (any ?query or #page aside); other
// items, such as scan page images, each have their own URL and group by
// nothing but their collection.
function pdfDocument(hit: MeiliHit): string {
  const url = hit.url.split(/[?#]/)[0]!.toLowerCase();
  return url.endsWith('.pdf') ? url : '';
}

// The order the lightbox and the gallery page through a collection:
// - by date: chat transcripts and email attachments are dated, scan pages
//   are not (undated hits come last);
// - then, among dated hits, by document, so each PDF's pages stay together;
// - then by page number (hits without one come last).
// Undated collections (scans) keep their plain page order. Email
// attachments, many dated PDFs in one collection, come in date order with
// each PDF's pages in a row, instead of all page 1s first, then all page 2s.
export function compareHitOrder(a: MeiliHit, b: MeiliHit): number {
  const dateA = a.date ?? null;
  const dateB = b.date ?? null;
  if (dateA !== dateB) {
    if (dateA === null) return 1;
    if (dateB === null) return -1;
    return dateA.localeCompare(dateB);
  }
  // Equal dates here: both dated alike, or both undated.
  const docA = dateA === null ? '' : pdfDocument(a);
  const docB = dateB === null ? '' : pdfDocument(b);
  if (docA !== docB) return docA.localeCompare(docB);
  if (a.page_number === b.page_number) return 0;
  return (a.page_number ?? Infinity) - (b.page_number ?? Infinity);
}

declare global {
  interface Window {
    favInstances?: FavConfig[];
  }
}
