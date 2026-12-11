import { describe, expect, it } from 'vitest';
import { compareHitOrder, type MeiliHit } from '../../src/ts/types';

const hit = (id: string, over: Partial<MeiliHit>): MeiliHit => ({
  id,
  type: 'document',
  title: '',
  text: '',
  collection: 'c',
  url: `https://site.test/${id}.jpg`,
  thumb_url: '',
  tags: [],
  date: null,
  page_number: null,
  ...over,
});
const order = (hits: MeiliHit[]) => [...hits].sort(compareHitOrder).map(h => h.id);

describe('compareHitOrder', () => {
  it('orders scan pages by page number', () => {
    expect(
      order([hit('p3', { page_number: 3 }), hit('p1', { page_number: 1 }), hit('p2', { page_number: 2 })]),
    ).toEqual(['p1', 'p2', 'p3']);
  });

  it('orders chat transcripts by date, and puts hits without either last', () => {
    expect(
      order([hit('none', {}), hit('later', { date: '2024-02-01' }), hit('earlier', { date: '2024-01-01' })]),
    ).toEqual(['earlier', 'later', 'none']);
  });

  it('keeps the pages of each PDF together, documents in date order', () => {
    // Email attachments: every item is dated, and the pages of one PDF share its URL.
    const doc = (name: string, date: string, page: number) =>
      hit(`${name}-${page}`, { url: `https://site.test/mail/${name}.pdf`, date, page_number: page });
    const hits = [
      doc('offerte', '2015-05-21', 6),
      doc('rapport', '2015-04-08', 1),
      hit('foto', { url: 'https://site.test/mail/foto.jpg', date: '2015-05-01', page_number: 1 }),
      doc('offerte', '2015-05-21', 1),
      doc('begroting', '2015-05-21', 2),
      doc('rapport', '2015-04-08', 2),
      doc('offerte', '2015-05-21', 5),
      doc('begroting', '2015-05-21', 1),
    ];
    expect(order(hits)).toEqual([
      'rapport-1',
      'rapport-2',
      'foto',
      'begroting-1',
      'begroting-2',
      'offerte-1',
      'offerte-5',
      'offerte-6',
    ]);
  });

  it('keeps undated PDF and image pages in plain page order', () => {
    const hits = [
      hit('pdf2', { url: 'https://site.test/boek.pdf', page_number: 2 }),
      hit('img3', { page_number: 3 }),
      hit('pdf1', { url: 'https://site.test/boek.pdf', page_number: 1 }),
    ];
    expect(order(hits)).toEqual(['pdf1', 'pdf2', 'img3']);
  });

  it('puts undated hits after dated ones, in either order', () => {
    const dated = hit('dated', { date: '2020-01-01', page_number: 9 });
    const undated = hit('undated', { page_number: 1 });
    expect(compareHitOrder(undated, dated)).toBeGreaterThan(0);
    expect(compareHitOrder(dated, undated)).toBeLessThan(0);
  });

  it('puts an image before a PDF of the same date', () => {
    const image = hit('foto', { url: 'https://site.test/mail/foto.jpg', date: '2020-01-01', page_number: 1 });
    const pdf = hit('pdf', { url: 'https://site.test/mail/brief.pdf', date: '2020-01-01', page_number: 1 });
    expect(order([pdf, image])).toEqual(['foto', 'pdf']);
  });

  it('treats a missing date like no date, in either order', () => {
    const a = hit('a', { date: undefined as unknown as null, page_number: 2 });
    const b = hit('b', { date: null, page_number: 1 });
    expect(compareHitOrder(a, b)).toBeGreaterThan(0);
    expect(compareHitOrder(b, a)).toBeLessThan(0);
  });

  it('treats a PDF URL with a query or another case as the same document', () => {
    const hits = [
      hit('b', { url: 'https://site.test/a.PDF?v=2', page_number: 2, date: '2020-01-01' }),
      hit('a', { url: 'https://site.test/a.pdf', page_number: 1, date: '2020-01-01' }),
    ];
    expect(order(hits)).toEqual(['a', 'b']);
  });
});
