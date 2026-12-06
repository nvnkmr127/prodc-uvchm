import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FlatList, Pressable, Text, View } from 'react-native';
import { api } from '../lib/api';

interface InboxItem {
  id: string;
  read_at: string | null;
  created_at: string;
  data: {
    title?: string;
    body?: string;
  };
}

export default function StaffNotificationsScreen() {
  const qc = useQueryClient();

  const { data = [] } = useQuery({
    queryKey: ['staff-notifications'],
    queryFn: () => api.get<InboxItem[]>('/staff/notifications'),
  });

  const markRead = useMutation({
    mutationFn: (id: string) => api.post(`/staff/notifications/${id}/read`),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['staff-notifications'] });
      void qc.invalidateQueries({ queryKey: ['staff-unread-count'] });
    },
  });

  const markAllRead = useMutation({
    mutationFn: () => api.post('/staff/notifications/read-all'),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['staff-notifications'] });
      void qc.invalidateQueries({ queryKey: ['staff-unread-count'] });
    },
  });

  return (
    <View style={{ flex: 1, padding: 16, backgroundColor: '#f8fafc' }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 12 }}>
        <Text style={{ fontSize: 18, fontWeight: '700' }}>Notifications</Text>
        <Pressable onPress={() => markAllRead.mutate()}>
          <Text style={{ color: '#2563eb', fontWeight: '600' }}>Mark all read</Text>
        </Pressable>
      </View>

      <FlatList
        data={data}
        keyExtractor={(item) => item.id}
        ListEmptyComponent={<Text style={{ color: '#64748b' }}>No notifications yet.</Text>}
        renderItem={({ item }) => (
          <Pressable
            onPress={() => !item.read_at && markRead.mutate(item.id)}
            style={{
              backgroundColor: item.read_at ? '#fff' : '#eff6ff',
              padding: 14,
              borderRadius: 8,
              marginBottom: 8,
            }}
          >
            <Text style={{ fontWeight: '600' }}>{item.data.title ?? 'Notification'}</Text>
            {item.data.body && (
              <Text style={{ marginTop: 4, color: '#475569' }}>{item.data.body}</Text>
            )}
          </Pressable>
        )}
      />
    </View>
  );
}
