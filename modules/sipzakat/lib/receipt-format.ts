/** Whole rupiah, up to the SIP Zakat transaction limit (9 trillion). */
export function terbilangRupiah(amount: string): string {
  if (!/^[0-9]+$/.test(amount)) return 'Nominal tidak valid';
  const value = Number(amount);
  if (!Number.isSafeInteger(value) || value > 9_000_000_000_000) return 'Nominal melebihi batas';
  const units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
  function words(number: number): string {
    if (number < 12) return units[Number(number)];
    if (number < 20) return `${words(number - 10)} belas`;
    if (number < 100) return `${words(Math.floor(number / 10))} puluh ${words(number % 10)}`.trim();
    if (number < 200) return `seratus ${words(number - 100)}`.trim();
    if (number < 1000) return `${words(Math.floor(number / 100))} ratus ${words(number % 100)}`.trim();
    if (number < 2000) return `seribu ${words(number - 1000)}`.trim();
    for (const [base, label] of [[1_000_000_000_000, 'triliun'], [1_000_000_000, 'miliar'], [1_000_000, 'juta'], [1000, 'ribu']] as const) {
      if (number >= base) return `${words(Math.floor(number / base))} ${label} ${words(number % base)}`.trim();
    }
    return '';
  }
  const phrase = value === 0 ? 'nol' : words(value);
  return `${phrase[0].toUpperCase()}${phrase.slice(1)} rupiah`;
}
