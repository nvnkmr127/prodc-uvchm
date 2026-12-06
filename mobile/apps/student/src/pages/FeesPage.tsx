import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface FeesSummary {
  total_fee: number;
  paid_amount: number;
  concession_amount: number;
  pending_amount: number;
}

interface Installment {
  id: number;
  category: string;
  remaining_amount: number;
  due_date: string | null;
  status: string;
}

interface PaymentItem {
  id: number;
  receipt_number: string;
  amount: number;
  payment_date: string | null;
  payment_method: string;
}

export function FeesPage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const prefix = role === 'parent' ? '/parent' : '';

  const { data: summary } = useQuery({
    queryKey: ['fees-summary', role],
    queryFn: () => api.get<FeesSummary>(`${prefix}/fees/summary`),
  });

  const { data: installments = [] } = useQuery({
    queryKey: ['fees-installments', role],
    queryFn: () => api.get<Installment[]>(`${prefix}/fees/installments`),
  });

  const { data: payments = [] } = useQuery({
    queryKey: ['fees-payments', role],
    queryFn: () => api.get<PaymentItem[]>(`${prefix}/payments`),
  });

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('tabs.fees')}</h2>
        {summary && (
          <div className="mt-3 grid grid-cols-2 gap-3 text-sm">
            <div>
              <div className="text-xs text-slate-500">{t('fees.total')}</div>
              <div className="font-semibold">₹{summary.total_fee}</div>
            </div>
            <div>
              <div className="text-xs text-slate-500">{t('fees.paid')}</div>
              <div className="font-semibold text-emerald-700">₹{summary.paid_amount}</div>
            </div>
            <div>
              <div className="text-xs text-slate-500">{t('fees.pending')}</div>
              <div className="font-semibold text-red-600">₹{summary.pending_amount}</div>
            </div>
            <div>
              <div className="text-xs text-slate-500">{t('fees.concession')}</div>
              <div className="font-semibold">₹{summary.concession_amount}</div>
            </div>
          </div>
        )}
      </div>

      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h3 className="text-sm font-semibold text-slate-900">{t('fees.installments')}</h3>
        <ul className="mt-2 divide-y divide-slate-100">
          {installments.map((item) => (
            <li key={item.id} className="flex justify-between py-2 text-sm">
              <div>
                <div className="font-medium">{item.category}</div>
                {item.due_date && <div className="text-xs text-slate-500">{item.due_date}</div>}
              </div>
              <div className="text-right">
                <div className="font-medium">₹{item.remaining_amount}</div>
                <div className="text-xs capitalize text-slate-500">{item.status}</div>
              </div>
            </li>
          ))}
        </ul>
      </div>

      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h3 className="text-sm font-semibold text-slate-900">{t('fees.payments')}</h3>
        <ul className="mt-2 divide-y divide-slate-100">
          {payments.map((p) => (
            <li key={p.id} className="flex justify-between py-2 text-sm">
              <div>
                <div className="font-medium">{p.receipt_number}</div>
                <div className="text-xs text-slate-500">{p.payment_date}</div>
              </div>
              <div className="font-semibold text-emerald-700">₹{p.amount}</div>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}
