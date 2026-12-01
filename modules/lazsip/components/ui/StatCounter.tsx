import { CalendarDays, Heart, UsersRound, Banknote } from "lucide-react";

type Icon = "fund" | "donors" | "beneficiaries" | "calendar";
const ICONS = { fund: Banknote, donors: UsersRound, beneficiaries: Heart, calendar: CalendarDays };

export function StatCounter({
  value,
  label,
  icon = "fund",
  className = "",
}: {
  value: string;
  label: string;
  icon?: Icon;
  className?: string;
}) {
  const StatIcon = ICONS[icon];
  return (
    <div className={`min-w-0 rounded-3xl bg-white p-4 sm:p-6 ${className}`}>
      <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-lazsip-primary-50 text-lazsip-primary-700">
        <StatIcon className="h-5 w-5" strokeWidth={2} aria-hidden="true" />
      </span>
      <p
        className="mt-4 truncate text-xl font-extrabold leading-tight tracking-tight text-lazsip-primary-900 sm:text-2xl lg:text-[1.65rem]"
        title={value}
      >
        {value}
      </p>
      <p className="mt-1 truncate text-sm text-lazsip-primary-800/60">{label}</p>
    </div>
  );
}
