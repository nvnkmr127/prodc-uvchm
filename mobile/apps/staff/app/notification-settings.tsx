import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Switch, Text, View } from 'react-native';
import { api } from '../lib/api';
import { STAFF_PREFERENCE_CATEGORIES } from '../lib/push-channels';

interface PrefItem {
  category: string;
  enabled: boolean;
}

export default function StaffNotificationSettingsScreen() {
  const qc = useQueryClient();

  const { data = [] } = useQuery({
    queryKey: ['staff-notification-preferences'],
    queryFn: () => api.get<PrefItem[]>('/staff/notification-preferences'),
  });

  const updatePref = useMutation({
    mutationFn: (pref: PrefItem) =>
      api.put('/staff/notification-preferences', { preferences: [pref] }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['staff-notification-preferences'] });
    },
  });

  const enabledMap = new Map(data.map((p) => [p.category, p.enabled]));

  return (
    <View style={{ flex: 1, padding: 16, backgroundColor: '#f8fafc' }}>
      <Text style={{ fontSize: 18, fontWeight: '700', marginBottom: 16 }}>
        Notification Preferences
      </Text>

      {STAFF_PREFERENCE_CATEGORIES.map((item) => {
        const value = enabledMap.get(item.category) ?? true;
        return (
          <View
            key={item.category}
            style={{
              flexDirection: 'row',
              justifyContent: 'space-between',
              alignItems: 'center',
              backgroundColor: '#fff',
              padding: 14,
              borderRadius: 8,
              marginBottom: 8,
            }}
          >
            <Text style={{ fontWeight: '500' }}>{item.label}</Text>
            <Switch
              value={value}
              onValueChange={(next) =>
                updatePref.mutate({ category: item.category, enabled: next })
              }
            />
          </View>
        );
      })}
    </View>
  );
}
