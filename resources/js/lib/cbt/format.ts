export const formatDateTime = (iso: string | null): string | null =>
    iso
        ? new Intl.DateTimeFormat(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(iso))
        : null;
