package expo.modules.calllog

import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import java.security.KeyStore
import java.security.MessageDigest
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

// The caller-ID directory (every lead's name and stage line) is sealed with an AES-256-GCM key that lives in
// the Android Keystore, and its lookup keys (the last 8 digits of a number) are hashed — so the preferences
// file is no use on its own, even on a rooted phone. Values that can't be read (key lost, old plain format)
// simply miss: the next directory sync rewrites them.
object DirectoryCrypto {
    private const val ALIAS = "uvchm_directory_key"
    private const val SALT = "uvchm.directory.v1:"

    private fun key(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getKey(ALIAS, null) as? SecretKey)?.let { return it }
        val gen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        gen.init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256)
                .build(),
        )
        return gen.generateKey()
    }

    fun hashKey(phoneKey: String): String =
        MessageDigest.getInstance("SHA-256").digest((SALT + phoneKey).toByteArray()).joinToString("") { "%02x".format(it) }

    fun seal(plain: String): String {
        val c = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.ENCRYPT_MODE, key()) }
        return Base64.encodeToString(c.iv + c.doFinal(plain.toByteArray()), Base64.NO_WRAP)
    }

    fun open(sealed: String): String? =
        try {
            val raw = Base64.decode(sealed, Base64.NO_WRAP)
            val c = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, raw.copyOfRange(0, 12))) }
            String(c.doFinal(raw.copyOfRange(12, raw.size)))
        } catch (e: Exception) {
            null
        }
}
