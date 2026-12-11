// Visible marker for placeholder content. The deploy gate fails if any 【仮】 reaches production.
export function Kari({ children }: { children: React.ReactNode }) {
  return <span data-kari className="text-warning">{children}</span>;
}
export function PhotoSlot({ label = '写真・仮', className = '' }: { label?: string; className?: string }) {
  return (
    <div aria-hidden="true" className={`grid place-items-center border border-dashed border-muted bg-placeholder text-sm text-text ${className}`}>
      {label}
    </div>
  );
}
