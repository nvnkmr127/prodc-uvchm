import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { FlatList, Pressable, Switch, Text, TextInput, View } from 'react-native';
import { api } from '../lib/api';
import {
  callLogAvailable,
  getWorkSimLabel,
  hasSignedCallNotice,
  isCallSyncEnabled,
  refreshCallerDirectory,
  requestCallLogPermission,
  setCallSyncEnabled,
  setWorkSimLabel,
  signCallNotice,
  syncCallsNow,
  useCallSyncStats,
} from '../lib/callLog';

interface CallLogRow {
  id: number;
  direction: 'outgoing' | 'incoming';
  started_at: string;
  duration_seconds: number;
  phone_last4: string | null;
  sim_label: string | null;
  user?: { id: number; name: string } | null;
  follow_up?: { id: number; notes: string; outcome: string | null } | null;
}

interface CallStatsResponse {
  total: number;
  outgoing: number;
  incoming: number;
  answered: number;
  missed: number;
  answer_rate: number | null;
}

export default function CallLogsScreen() {
  const queryClient = useQueryClient();
  const [noticeSigned, setNoticeSigned] = useState<boolean | null>(null);
  const [syncEnabled, setSyncEnabledState] = useState(true);
  const [workSim, setWorkSim] = useState('');
  const [statusFilter, setStatusFilter] = useState<'all' | 'outgoing' | 'incoming' | 'missed'>('all');
  const [noteCallId, setNoteCallId] = useState<number | null>(null);
  const [noteText, setNoteText] = useState('');
  const { lastSync } = useCallSyncStats();

  useEffect(() => {
    void (async () => {
      const [signed, enabled, sim] = await Promise.all([
        hasSignedCallNotice(),
        isCallSyncEnabled(),
        getWorkSimLabel(),
      ]);
      setNoticeSigned(signed);
      setSyncEnabledState(enabled);
      setWorkSim(sim);
    })();
  }, []);

  const callsQuery = useQuery({
    queryKey: ['staff-calls', statusFilter],
    queryFn: () => api.get<CallLogRow[]>(`/staff/calls?status=${statusFilter}&range=7d`),
    enabled: noticeSigned === true,
  });

  const statsQuery = useQuery({
    queryKey: ['staff-calls-stats'],
    queryFn: () => api.get<CallStatsResponse>('/staff/calls/stats?range=7d'),
    enabled: noticeSigned === true,
  });

  const syncMutation = useMutation({
    mutationFn: async () => {
      await requestCallLogPermission();
      await refreshCallerDirectory();
      return syncCallsNow();
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['staff-calls'] });
      void queryClient.invalidateQueries({ queryKey: ['staff-calls-stats'] });
    },
  });

  const noteMutation = useMutation({
    mutationFn: ({ callId, notes }: { callId: number; notes: string }) =>
      api.post(`/staff/calls/${callId}/note`, { notes }),
    onSuccess: () => {
      setNoteCallId(null);
      setNoteText('');
      void queryClient.invalidateQueries({ queryKey: ['staff-calls'] });
    },
  });

  if (noticeSigned === null) {
    return null;
  }

  if (!noticeSigned) {
    return (
      <View style={{ flex: 1, padding: 20, justifyContent: 'center', backgroundColor: '#f8fafc', gap: 12 }}>
        <Text style={{ fontSize: 20, fontWeight: '700', color: '#0f172a' }}>
          Call Log & Privacy Notice
        </Text>
        <Text style={{ fontSize: 14, color: '#334155', lineHeight: 20 }}>
          UVCHM Staff logs only calls with registered students, parents, and admission enquiries.
          Personal calls never leave your phone. You can set your Work SIM label below so only work
          SIM calls are tagged.
        </Text>
        <TextInput
          value={workSim}
          onChangeText={setWorkSim}
          placeholder="Work SIM label (optional, e.g. SIM 1 - Office)"
          style={{ backgroundColor: '#fff', borderWidth: 1, borderColor: '#cbd5e1', borderRadius: 8, padding: 12 }}
        />
        <Pressable
          onPress={() => {
            void (async () => {
              await setWorkSimLabel(workSim);
              await signCallNotice();
              setNoticeSigned(true);
              setSyncEnabledState(true);
            })();
          }}
          style={{ backgroundColor: '#2563eb', padding: 14, borderRadius: 8, alignItems: 'center' }}
        >
          <Text style={{ color: '#fff', fontWeight: '600' }}>I Understand & Continue</Text>
        </Pressable>
      </View>
    );
  }

  const stats = statsQuery.data;
  const calls = callsQuery.data ?? [];

  return (
    <View style={{ flex: 1, padding: 16, backgroundColor: '#f8fafc', gap: 12 }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <Text style={{ fontSize: 18, fontWeight: '700' }}>Call Logs</Text>
        {callLogAvailable && (
          <Pressable
            onPress={() => syncMutation.mutate()}
            disabled={syncMutation.isPending}
            style={{ backgroundColor: '#2563eb', paddingHorizontal: 12, paddingVertical: 8, borderRadius: 6 }}
          >
            <Text style={{ color: '#fff', fontWeight: '600', fontSize: 12 }}>
              {syncMutation.isPending ? 'Syncing...' : 'Sync Now'}
            </Text>
          </Pressable>
        )}
      </View>

      <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, gap: 8 }}>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <Text style={{ fontWeight: '600', fontSize: 13 }}>Auto Call Sync</Text>
          <Switch
            value={syncEnabled}
            onValueChange={(val) => {
              setSyncEnabledState(val);
              void setCallSyncEnabled(val);
            }}
          />
        </View>
        <TextInput
          value={workSim}
          onChangeText={setWorkSim}
          onBlur={() => void setWorkSimLabel(workSim)}
          placeholder="Work SIM label (e.g. SIM 1)"
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8, fontSize: 13 }}
        />
        {lastSync && (
          <Text style={{ fontSize: 11, color: '#64748b' }}>
            Last synced: {new Date(lastSync).toLocaleString()}
          </Text>
        )}
      </View>

      {stats && (
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <View style={{ flex: 1, backgroundColor: '#fff', padding: 10, borderRadius: 8 }}>
            <Text style={{ fontSize: 11, color: '#64748b' }}>Total (7d)</Text>
            <Text style={{ fontSize: 16, fontWeight: '700' }}>{stats.total}</Text>
          </View>
          <View style={{ flex: 1, backgroundColor: '#fff', padding: 10, borderRadius: 8 }}>
            <Text style={{ fontSize: 11, color: '#64748b' }}>Missed</Text>
            <Text style={{ fontSize: 16, fontWeight: '700', color: '#dc2626' }}>{stats.missed}</Text>
          </View>
          <View style={{ flex: 1, backgroundColor: '#fff', padding: 10, borderRadius: 8 }}>
            <Text style={{ fontSize: 11, color: '#64748b' }}>Answer Rate</Text>
            <Text style={{ fontSize: 16, fontWeight: '700' }}>
              {stats.answer_rate !== null ? `${stats.answer_rate}%` : '—'}
            </Text>
          </View>
        </View>
      )}

      <View style={{ flexDirection: 'row', gap: 6 }}>
        {(['all', 'outgoing', 'incoming', 'missed'] as const).map((f) => (
          <Pressable
            key={f}
            onPress={() => setStatusFilter(f)}
            style={{
              paddingHorizontal: 10,
              paddingVertical: 6,
              borderRadius: 6,
              backgroundColor: statusFilter === f ? '#2563eb' : '#e2e8f0',
            }}
          >
            <Text style={{ color: statusFilter === f ? '#fff' : '#0f172a', fontSize: 12 }}>{f}</Text>
          </Pressable>
        ))}
      </View>

      {noteCallId !== null && (
        <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, gap: 8 }}>
          <TextInput
            value={noteText}
            onChangeText={setNoteText}
            placeholder="Add follow-up note..."
            style={{ borderWidth: 1, borderColor: '#cbd5e1', borderRadius: 6, padding: 8 }}
          />
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Pressable
              onPress={() => noteMutation.mutate({ callId: noteCallId, notes: noteText })}
              style={{ backgroundColor: '#2563eb', paddingHorizontal: 12, paddingVertical: 8, borderRadius: 6 }}
            >
              <Text style={{ color: '#fff', fontSize: 12, fontWeight: '600' }}>Save Note</Text>
            </Pressable>
            <Pressable
              onPress={() => {
                setNoteCallId(null);
                setNoteText('');
              }}
              style={{ paddingHorizontal: 12, paddingVertical: 8 }}
            >
              <Text style={{ color: '#64748b', fontSize: 12 }}>Cancel</Text>
            </Pressable>
          </View>
        </View>
      )}

      <FlatList
        data={calls}
        keyExtractor={(item) => String(item.id)}
        renderItem={({ item }) => (
          <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 8 }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
              <Text style={{ fontWeight: '600' }}>
                {item.direction.toUpperCase()} · ***{item.phone_last4 ?? '????'}
              </Text>
              <Text style={{ fontSize: 12, color: '#64748b' }}>{item.duration_seconds}s</Text>
            </View>
            <Text style={{ fontSize: 12, color: '#64748b', marginTop: 2 }}>
              {new Date(item.started_at).toLocaleString()}
              {item.sim_label ? ` · ${item.sim_label}` : ''}
            </Text>
            {item.follow_up ? (
              <Text style={{ fontSize: 12, color: '#0f172a', marginTop: 4 }}>
                Note: {item.follow_up.notes}
              </Text>
            ) : (
              <Pressable onPress={() => setNoteCallId(item.id)} style={{ marginTop: 6 }}>
                <Text style={{ color: '#2563eb', fontSize: 12, fontWeight: '600' }}>+ Add Note</Text>
              </Pressable>
            )}
          </View>
        )}
      />
    </View>
  );
}
