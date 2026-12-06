import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { FlatList, Pressable, Text, TextInput, View } from 'react-native';
import { api } from '../../lib/api';
import { useAuth } from '../../lib/auth';
import { buildMenuForPermissions } from '../../lib/menu';

interface SearchResult {
  students: Array<{ id: number; name: string; enrollment_number: string }>;
  courses: Array<{ id: number; name: string }>;
}

export default function StaffHomeScreen() {
  const { user, logout } = useAuth();
  const [query, setQuery] = useState('');

  const { data: searchResults } = useQuery({
    queryKey: ['global-search', query],
    queryFn: () => api.get<SearchResult>(`/staff/global-search?q=${encodeURIComponent(query)}`),
    enabled: query.trim().length >= 2,
  });

  const menuItems = buildMenuForPermissions(user?.permissions ?? [], user?.roles ?? []);

  return (
    <View style={{ flex: 1, padding: 16, backgroundColor: '#f8fafc' }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 12 }}>
        <Text style={{ fontSize: 18, fontWeight: '700' }}>Hi, {user?.name}</Text>
        <Pressable onPress={() => void logout()}>
          <Text style={{ color: '#dc2626', fontWeight: '600' }}>Sign Out</Text>
        </Pressable>
      </View>

      <TextInput
        value={query}
        onChangeText={setQuery}
        placeholder="Search students by name, enrollment, mobile..."
        style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 12 }}
      />

      {searchResults && searchResults.students.length > 0 && (
        <View style={{ backgroundColor: '#fff', borderRadius: 8, padding: 12, marginBottom: 12 }}>
          {searchResults.students.map((s) => (
            <Text key={s.id} style={{ paddingVertical: 4 }}>
              {s.name} ({s.enrollment_number})
            </Text>
          ))}
        </View>
      )}

      <FlatList
        data={menuItems}
        keyExtractor={(item) => item.key}
        renderItem={({ item }) => (
          <View style={{ backgroundColor: '#fff', padding: 14, borderRadius: 8, marginBottom: 8 }}>
            <Text style={{ fontWeight: '600' }}>{item.title}</Text>
          </View>
        )}
      />
    </View>
  );
}
