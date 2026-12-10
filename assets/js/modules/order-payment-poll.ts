/**
 * After Stripe checkout, WC can lag behind (webhook / verify). While the
 * “Pagamento in elaborazione…” banner is shown, poll until the UI leaves the
 * in-flight state — paid (stepper) or retry needed (Paga ora) — then reload.
 */

type PaymentStatusResponse = {
  success?: boolean;
  data?: {
    ready?: boolean;
    reload?: string;
  };
};

const POLL_INTERVAL_MS = 2500;
const MAX_ATTEMPTS = 40; // ~100s

async function fetchPaymentStatus(url: string): Promise<PaymentStatusResponse | null> {
  try {
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) {
      return null;
    }
    return (await response.json()) as PaymentStatusResponse;
  } catch {
    return null;
  }
}

function startPolling(el: HTMLElement): void {
  const pollUrl = el.getAttribute('data-order-payment-poll');
  if (!pollUrl) {
    return;
  }

  const reloadUrl = el.getAttribute('data-order-payment-reload') || '';
  let attempts = 0;
  let timer = 0;
  let inFlight = false;
  let stopped = false;

  const stop = (): void => {
    stopped = true;
    window.clearTimeout(timer);
  };

  const schedule = (): void => {
    if (stopped || attempts >= MAX_ATTEMPTS) {
      return;
    }
    timer = window.setTimeout(() => {
      void tick();
    }, POLL_INTERVAL_MS);
  };

  const tick = async (): Promise<void> => {
    if (stopped || inFlight) {
      return;
    }

    if (document.visibilityState === 'hidden') {
      return;
    }

    inFlight = true;
    attempts += 1;

    const payload = await fetchPaymentStatus(pollUrl);
    inFlight = false;

    if (stopped) {
      return;
    }

    const ready = Boolean(payload?.success && payload.data?.ready);
    if (ready) {
      stop();
      const target = payload?.data?.reload || reloadUrl;
      if (target) {
        window.location.assign(target);
      } else {
        window.location.reload();
      }
      return;
    }

    if (attempts >= MAX_ATTEMPTS) {
      stop();
      return;
    }

    schedule();
  };

  schedule();

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible' || stopped || attempts >= MAX_ATTEMPTS) {
      return;
    }
    window.clearTimeout(timer);
    void tick();
  });
}

export function initOrderPaymentPoll(): void {
  document.querySelectorAll<HTMLElement>('[data-order-payment-poll]').forEach((el) => {
    startPolling(el);
  });
}
