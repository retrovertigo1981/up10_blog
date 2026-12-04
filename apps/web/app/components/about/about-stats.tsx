import type { Stat } from "@up10/api-client";

import { AnimatedCounter } from "~/components/ui/animated-counter";

export function AboutStats({ stats }: { stats: Stat[] }) {
  if (stats.length === 0) return null;

  return (
    <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-1">
      {stats.map((stat) => (
        <div key={stat.id} className="bg-wine text-cream rounded-card px-6 py-5">
          <p className="font-heading text-[clamp(2rem,5vw,3rem)] leading-none">
            <AnimatedCounter
              value={stat.value}
              prefix={stat.prefix}
              suffix={stat.suffix}
              format={stat.format === "plain" ? "plain" : "number"}
              animate={stat.animated ?? true}
            />
          </p>
          <p className="text-cream/75 mt-2 text-sm leading-snug">{stat.label}</p>
        </div>
      ))}
    </div>
  );
}
