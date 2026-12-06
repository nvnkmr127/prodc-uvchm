import { ApiError } from '@uvchm/api-client';
import { useState } from 'react';
import { Pressable, Text, TextInput, View } from 'react-native';
import { useAuth } from '../lib/auth';

export default function LoginScreen() {
  const { login, verifyOtp } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [otp, setOtp] = useState('');
  const [otpStep, setOtpStep] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const handleLogin = async () => {
    setBusy(true);
    setErrorMsg(null);
    try {
      const { otpRequired } = await login(email.trim(), password);
      if (otpRequired) {
        setOtpStep(true);
      }
    } catch (err) {
      setErrorMsg(err instanceof ApiError ? err.message : 'Login failed');
    } finally {
      setBusy(false);
    }
  };

  const handleVerifyOtp = async () => {
    setBusy(true);
    setErrorMsg(null);
    try {
      await verifyOtp(email.trim(), otp.trim());
    } catch (err) {
      setErrorMsg(err instanceof ApiError ? err.message : 'OTP verification failed');
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={{ flex: 1, justifyContent: 'center', padding: 24, backgroundColor: '#f8fafc' }}>
      <Text style={{ fontSize: 24, fontWeight: '700', marginBottom: 20 }}>UVCHM Staff</Text>

      {errorMsg && (
        <Text style={{ color: '#b91c1c', marginBottom: 12 }}>{errorMsg}</Text>
      )}

      {!otpStep ? (
        <>
          <TextInput
            value={email}
            onChangeText={setEmail}
            placeholder="Staff Email"
            autoCapitalize="none"
            keyboardType="email-address"
            style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 12 }}
          />
          <TextInput
            value={password}
            onChangeText={setPassword}
            placeholder="Password"
            secureTextEntry
            style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 16 }}
          />
          <Pressable
            disabled={busy}
            onPress={() => void handleLogin()}
            style={{ backgroundColor: '#2563eb', padding: 14, borderRadius: 8, alignItems: 'center' }}
          >
            <Text style={{ color: '#fff', fontWeight: '600' }}>Sign In</Text>
          </Pressable>
        </>
      ) : (
        <>
          <TextInput
            value={otp}
            onChangeText={setOtp}
            placeholder="6-digit OTP"
            keyboardType="number-pad"
            maxLength={6}
            style={{ backgroundColor: '#fff', padding: 12, borderRadius: 8, marginBottom: 16 }}
          />
          <Pressable
            disabled={busy}
            onPress={() => void handleVerifyOtp()}
            style={{ backgroundColor: '#2563eb', padding: 14, borderRadius: 8, alignItems: 'center' }}
          >
            <Text style={{ color: '#fff', fontWeight: '600' }}>Verify OTP</Text>
          </Pressable>
        </>
      )}
    </View>
  );
}
