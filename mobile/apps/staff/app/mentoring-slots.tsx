import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { FlatList, Pressable, Text, TextInput, View } from 'react-native';
import { api } from '../lib/api';

interface StaffSlot {
  id: number;
  starts_at: string;
  ends_at: string;
  capacity: number;
  mode: string;
  notes: string | null;
  bookings?: Array<{ id: number; status: string; student?: { name: string } }>;
}

export default function MentoringSlotsScreen() {
  const queryClient = useQueryClient();
  const [startsAt, setStartsAt] = useState('');
  const [endsAt, setEndsAt] = useState('');
  const [capacity, setCapacity] = useState('1');
  const [mode, setMode] = useState<'in_person' | 'online' | 'phone'>('in_person');

  const { data: slots = [] } = useQuery({
    queryKey: ['staff-mentoring-slots'],
    queryFn: () => api.get<StaffSlot[]>('/staff/mentoring/slots'),
  });

  const createSlot = useMutation({
    mutationFn: () =>
      api.post('/staff/mentoring/slots', {
        starts_at: startsAt,
        ends_at: endsAt,
        capacity: Number(capacity) || 1,
        mode,
      }),
    onSuccess: () => {
      setStartsAt('');
      setEndsAt('');
      void queryClient.invalidateQueries({ queryKey: ['staff-mentoring-slots'] });
    },
  });

  const deleteSlot = useMutation({
    mutationFn: (id: number) => api.delete(`/staff/mentoring/slots/${id}`),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['staff-mentoring-slots'] });
    },
  });

  return (
    <View style={{ flex: 1, padding: 16, backgroundColor: '#f8fafc', gap: 12 }}>
      <Text style={{ fontSize: 18, fontWeight: '700' }}>Mentoring Slots</Text>

      <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, gap: 8 }}>
        <TextInput
          value={startsAt}
          onChangeText={setStartsAt}
          placeholder="Starts at (YYYY-MM-DD HH:MM)"
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
        />
        <TextInput
          value={endsAt}
          onChangeText={setEndsAt}
          placeholder="Ends at (YYYY-MM-DD HH:MM)"
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
        />
        <View style={{ flexDirection: 'row', gap: 8 }}>
          {(['in_person', 'online', 'phone'] as const).map((m) => (
            <Pressable
              key={m}
              onPress={() => setMode(m)}
              style={{
                paddingHorizontal: 10,
                paddingVertical: 6,
                borderRadius: 6,
                backgroundColor: mode === m ? '#2563eb' : '#e2e8f0',
              }}
            >
              <Text style={{ color: mode === m ? '#fff' : '#0f172a', fontSize: 12 }}>{m}</Text>
            </Pressable>
          ))}
        </View>
        <TextInput
          value={capacity}
          onChangeText={setCapacity}
          keyboardType="number-pad"
          placeholder="Capacity"
          style={{ borderWidth: 1, borderColor: '#e2e8f0', borderRadius: 6, padding: 8 }}
        />
        <Pressable
          onPress={() => createSlot.mutate()}
          disabled={!startsAt || !endsAt || createSlot.isPending}
          style={{ backgroundColor: '#2563eb', padding: 10, borderRadius: 6, alignItems: 'center' }}
        >
          <Text style={{ color: '#fff', fontWeight: '600' }}>Add Slot</Text>
        </Pressable>
      </View>

      <FlatList
        data={slots}
        keyExtractor={(item) => String(item.id)}
        renderItem={({ item }) => (
          <View style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 8 }}>
            <Text style={{ fontWeight: '600' }}>
              {item.starts_at} → {item.ends_at}
            </Text>
            <Text style={{ color: '#64748b', fontSize: 12 }}>
              {item.mode} · Capacity {item.capacity} · Bookings {item.bookings?.length ?? 0}
            </Text>
            <Pressable onPress={() => deleteSlot.mutate(item.id)} style={{ marginTop: 6 }}>
              <Text style={{ color: '#dc2626', fontSize: 12, fontWeight: '600' }}>Delete Slot</Text>
            </Pressable>
          </View>
        )}
      />
    </View>
  );
}
