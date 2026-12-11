export function PageHead({ title, lead }: { title: string; lead?: string }) {
  return (
    <div className="px-6 pb-6 pt-12 md:px-12 md:pt-16">
      <h1 className="font-display text-xl font-extrabold md:text-display">{title}</h1>
      {lead && <p className="mt-3 max-w-prose text-muted">{lead}</p>}
    </div>
  );
}
