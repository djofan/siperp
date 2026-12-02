export function isValidPhone(value: unknown): boolean {
  if (typeof value !== "string") return false;
  // Copying from WhatsApp can include invisible direction marks or nonbreaking spaces.
  const phone = value.replace(/[\u200B-\u200F\u202A-\u202E\u2060\u2066-\u2069\uFEFF]/g, "").replace(/[\u00A0\u202F]/g, " ").trim(), digits = phone.replace(/\D/g, "");
  return phone.length <= 30 && /^\+?[0-9 ()-]+$/.test(phone)
    && !/[()]/.test(phone.replace(/\([0-9]+\)/g, ""))
    && digits.length >= 8 && digits.length <= 15
    && !(phone.startsWith("+") && digits.startsWith("0"));
}
