import type { Route } from "./+types/newsletter";

import { useEffect, useRef, useState } from "react";
import { ApiClientError } from "@up10/api-client";

import { api, siteUrl } from "~/lib/api";

async function loadIssue(number: string) {
  const parsed = Number(number);

  if (!Number.isInteger(parsed) || parsed < 1) {
    throw new Response("Edición no encontrada", { status: 404 });
  }

  try {
    const { data } = await api.newsletterIssue(parsed);
    return { issue: data };
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 404) {
      throw new Response("Edición no encontrada", { status: 404 });
    }

    throw error;
  }
}

export async function clientLoader({ params }: Route.ClientLoaderArgs) {
  return loadIssue(params.number);
}
clientLoader.hydrate = import.meta.env.VITE_LIVE_CONTENT !== "false";

export const meta: Route.MetaFunction = ({ loaderData }) => {
  const issue = loaderData?.issue;

  if (!issue) {
    return [{ title: "Newsletter — UP10" }];
  }

  const canonical = `${siteUrl}/newsletter/${issue.number}`;
  const description = issue.preheader || issue.subject;

  return [
    { title: `${issue.subject} — UP10` },
    { name: "description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:title", content: issue.subject },
    { property: "og:description", content: description },
    { property: "og:url", content: canonical },
    { tagName: "link", rel: "canonical", href: canonical },
  ];
};

export default function Newsletter({ loaderData }: Route.ComponentProps) {
  const { issue } = loaderData;
  const iframeRef = useRef<HTMLIFrameElement>(null);
  const [height, setHeight] = useState(1200);

  useEffect(() => {
    const iframe = iframeRef.current;

    if (!iframe) {
      return;
    }

    const update = () => {
      const doc = iframe.contentDocument;

      if (!doc) {
        return;
      }

      const next = Math.max(doc.documentElement.scrollHeight, doc.body?.scrollHeight ?? 0);

      if (next > 0) {
        setHeight(next);
      }
    };

    iframe.addEventListener("load", update);
    window.addEventListener("resize", update);
    update();

    return () => {
      iframe.removeEventListener("load", update);
      window.removeEventListener("resize", update);
    };
  }, [issue.html]);

  return (
    <main className="bg-cream min-h-screen">
      <iframe
        ref={iframeRef}
        title={`${issue.subject} — UP10`}
        srcDoc={issue.html}
        className="block w-full border-0"
        style={{ height }}
      />
    </main>
  );
}
