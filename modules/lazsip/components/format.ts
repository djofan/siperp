export function formatRupiah(value: number): string {
  return new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
  }).format(value);
}

export function formatDate(date: Date): string {
  return new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "long", year: "numeric" }).format(date);
}

export function formatDateTime(date: Date): string {
  return new Intl.DateTimeFormat("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  }).format(date);
}

export function formatNumber(value: number): string {
  return new Intl.NumberFormat("id-ID").format(value);
}

export function formatStatisticCount(value: string | undefined, fallback: number): string {
  const match = value?.trim().match(/^(\d+|\d{1,3}(?:\.\d{3})+)\s*(\+)?$/);
  const count = match ? Number(match[1].replaceAll(".", "")) : NaN;
  return Number.isSafeInteger(count) && count >= 0
    ? `${formatNumber(count)}${match?.[2] ?? ""}`
    : formatNumber(fallback);
}

export function formatCalendarParts(date: Date): { day: number; month: string } {
  const month = new Intl.DateTimeFormat("id-ID", { month: "short" }).format(date).replace(".", "").toUpperCase();
  return { day: date.getDate(), month };
}

export function formatNewsDate(newsDate: string | null | undefined, createdAt: Date): string {
  if (!newsDate) return formatDate(createdAt);
  return new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(`${newsDate}T00:00:00Z`));
}
