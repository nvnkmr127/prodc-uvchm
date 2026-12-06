import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { FlatList, Pressable, Text, TextInput, View } from 'react-native';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';

interface AnnouncementItem {
  id: number;
  title: string;
  body: string;
  channel: string;
  send_at: string | null;
  sent_at: string | null;
  recipients_count: number;
  creator?: { id: number; name: string } | null;
}

interface PushStats {
  sent: number;
  delivered: number;
  failed: number;
  notifications_off_devices: number;
  active_devices: number;
}

export default function AnnouncementsScreen() {
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const canViewStats =
    user?.roles.includes('super-admin') || user?.permissions.includes('manage settings');

  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [sendAll, setSendAll] = useState(true);
  const [batchIds, setBatchIds] = useState('');
  const [courseIds, setCourseIds] = useState('');
  const [rolesText, setRolesText] = useState('');
  const [channel, setChannel] = useState<'announcements' | 'urgent'>('announcements');
  const [sendAt, setSendAt] = useState('');

  const { data: announcements = [] } = useQuery({
    queryKey: ['staff-announcements'],
    queryFn: () => api.get<AnnouncementItem[]>('/staff/announcements'),
  });

  const { data: stats } = useQuery({
    queryKey: ['staff-push-stats'],
    queryFn: () => api.get<PushStats>('/staff/push/stats'),
    enabled: Boolean(canViewStats),
  });

  const createAnnouncement = useMutation({
    mutationFn: () => {
      const parseInts = (raw: string) =>
        raw
          .split(',')
          .map((s) => Number(s.trim()))
          .filter((n) => Number.isInteger(n) && n > 0);
      const parseStrings = (raw: string) =>
        raw
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean);

      return api.post<AnnouncementItem>('/staff/announcements', {
        title: title.trim(),
        body: body.trim(),
        channel,
        send_at: sendAt.trim() !== '' ? sendAt.trim() : null,
        audience: sendAll
          ? { all: true }
          : {
              batches: parseInts(batchIds),
              courses: parseInts(courseIds),
              roles: parseStrings(rolesText),
            },
      });
    },
    onSuccess: () => {
      setTitle('');
      setBody('');
      setSendAt('');
      void queryClient.invalidateQueries({ queryKey: ['staff-announcements'] });
      if (canViewStats) {
        void queryClient.invalidateQueries({ queryKey: ['staff-push-stats'] });
      }
    },
  });

  return (
    <View style={{ flex: 1, padding: 16, backgroundColor: '#f8fafc', gap: 12 }}>
      <Text style={{ fontSize: 18, fontWeight: '700' }}>Announcements</Text>

      {stats && (
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <View style={{ flex: 1, backgroundColor: '#fff', padding: 10, borderRadius: 8 }}>
            <Text style={{ fontSize: 11, color: '#64748b' }}>Sent</Text>
            <Text style={{ fontSize: 16, fontWeight: '700' }}>{stats.sent}</Text>
          </View>
          <View style={{ flex: 1, backgroundColor: '#fff', padding: 10, borderRadius: 8 }}>
            <Text style={{ fontSize: 11, color: '#64748b' }}>Failed</Text>
            <Text style={{ fontSize: 16, fontWeight: '700', color: '#dc2626' }}>{stats.failed}</Text>
          </View>
          <View style={{ flex: 1, backgroundColor: '#fff', padding: 10, borderRadius: 8 }}>
            <Text style={{ fontSize: 11, color: '#64748b' }}>Push Off</Text>
            <Text style={{ fontSize: 16, fontWeight: '700', color: '#d97706' }}>
              {stats.notifications_off_devices}
            </Text>
          </View>
        </View>
      )}

      <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, gap: 8 }}>
        <TextInput
          value={title}
          onChangeText={setTitle}
          placeholder="Announcement title"
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
        />
        <TextInput
          value={body}
          onChangeText={setBody}
          placeholder="Message body"
          multiline
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8, minHeight: 64 }}
        />

        <View style={{ flexDirection: 'row', gap: 8 }}>
          {(['announcements', 'urgent'] as const).map((c) => (
            <Pressable
              key={c}
              onPress={() => setChannel(c)}
              style={{
                paddingVertical: 6,
                paddingHorizontal: 10,
                borderRadius: 6,
                backgroundColor: channel === c ? '#2563eb' : '#e2e8f0',
              }}
            >
              <Text style={{ color: channel === c ? '#fff' : '#0f172a', fontWeight: '600' }}>{c}</Text>
            </Pressable>
          ))}
          <Pressable
            onPress={() => setSendAll((v) => !v)}
            style={{
              paddingVertical: 6,
              paddingHorizontal: 10,
              borderRadius: 6,
              backgroundColor: sendAll ? '#059669' : '#e2e8f0',
            }}
          >
            <Text style={{ color: sendAll ? '#fff' : '#0f172a', fontWeight: '600' }}>
              {sendAll ? 'All' : 'Custom Audience'}
            </Text>
          </Pressable>
        </View>

        {!sendAll && (
          <View style={{ gap: 6 }}>
            <TextInput
              value={batchIds}
              onChangeText={setBatchIds}
              placeholder="Batch IDs (comma-separated)"
              style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
            />
            <TextInput
              value={courseIds}
              onChangeText={setCourseIds}
              placeholder="Course IDs (comma-separated)"
              style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
            />
            <TextInput
              value={rolesText}
              onChangeText={setRolesText}
              placeholder="Roles (e.g. faculty,staff)"
              style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
            />
          </View>
        )}

        <TextInput
          value={sendAt}
          onChangeText={setSendAt}
          placeholder="Schedule IST (optional, YYYY-MM-DD HH:MM)"
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
        />

        <Pressable
          onPress={() => createAnnouncement.mutate()}
          disabled={createAnnouncement.isPending || title.trim() === '' || body.trim() === ''}
          style={{ backgroundColor: '#2563eb', padding: 10, borderRadius: 6, alignItems: 'center' }}
        >
          <Text style={{ color: '#fff', fontWeight: '600' }}>
            {createAnnouncement.isPending ? 'Sending...' : sendAt.trim() !== '' ? 'Schedule' : 'Send Now'}
          </Text>
        </Pressable>
      </View>

      <FlatList
        data={announcements}
        keyExtractor={(item) => String(item.id)}
        renderItem={({ item }) => (
          <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 8 }}>
            <Text style={{ fontWeight: '700' }}>{item.title}</Text>
            <Text style={{ color: '#475569', marginTop: 2 }}>{item.body}</Text>
            <Text style={{ color: '#64748b', fontSize: 12, marginTop: 4 }}>
              {item.channel} · {item.recipients_count} recipients ·{' '}
              {item.sent_at ? 'Sent' : item.send_at ? `Scheduled ${item.send_at}` : 'Pending'}
            </Text>
          </View>
        )}
      />
    </View>
  );
}
