package expo.modules.calllog

import android.Manifest
import android.app.ActivityManager
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.PixelFormat
import android.graphics.drawable.GradientDrawable
import android.net.Uri
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.provider.CallLog
import android.provider.Settings
import android.telephony.TelephonyManager
import android.view.Gravity
import android.view.View
import android.view.WindowManager
import android.widget.TextView
import org.json.JSONArray
import org.json.JSONObject

// Phone-state broadcasts, for calls from and to leads (numbers in the caller ID directory JS keeps in sync):
//   • ringing → pop-up over the incoming-call screen with lead name & status
//   • ended without being answered → "Missed call from [Name]" notification immediately
//   • ended with talk time → "Call ended with [Name]" notification + onCallEnded event to React Native
class CallerIdReceiver : BroadcastReceiver() {
    companion object {
        private var overlayView: View? = null

        const val DIRECTORY = "uvchm_caller_id"
        private const val STATE = "uvchm_call_state"
        const val ALERTS = "uvchm_missed_alerts"
        private const val CHANNEL_ID = "leads" // same channel the app's lead pushes use (lib/push.ts)
        private const val KEEP_ALERTS_MS = 2L * 24 * 60 * 60 * 1000

        // Same key as the app and the server: the number's last 8 digits.
        fun phoneKey(number: String?): String? {
            val digits = (number ?: "").filter { it.isDigit() }
            return if (digits.length < 6) null else digits.takeLast(8)
        }

        // Missed-call alerts shown on this phone: [{"key","at"}], newest last, pruned to 2 days.
        fun readAlerts(context: Context): JSONArray =
            try {
                JSONArray(context.getSharedPreferences(ALERTS, Context.MODE_PRIVATE).getString("list", "[]"))
            } catch (e: Exception) {
                JSONArray()
            }
    }

    data class RecentCall(val id: String, val number: String, val type: Int, val date: Long, val duration: Int)

    private fun getRecentCall(context: Context): RecentCall? {
        if (context.checkSelfPermission(Manifest.permission.READ_CALL_LOG) != PackageManager.PERMISSION_GRANTED) return null
        val cutoff = System.currentTimeMillis() - 120_000L
        return try {
            context.contentResolver.query(
                CallLog.Calls.CONTENT_URI,
                arrayOf(CallLog.Calls._ID, CallLog.Calls.NUMBER, CallLog.Calls.TYPE, CallLog.Calls.DATE, CallLog.Calls.DURATION),
                "${CallLog.Calls.DATE} >= ?",
                arrayOf(cutoff.toString()),
                "${CallLog.Calls.DATE} DESC"
            )?.use { c ->
                if (c.moveToFirst()) {
                    RecentCall(
                        id = c.getLong(0).toString(),
                        number = c.getString(1) ?: "",
                        type = c.getInt(2),
                        date = c.getLong(3),
                        duration = c.getLong(4).toInt()
                    )
                } else null
            }
        } catch (e: Exception) {
            null
        }
    }

    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action != TelephonyManager.ACTION_PHONE_STATE_CHANGED) return
        try {
            val state = intent.getStringExtra(TelephonyManager.EXTRA_STATE)
            val number = intent.getStringExtra(TelephonyManager.EXTRA_INCOMING_NUMBER)
            val call = context.getSharedPreferences(STATE, Context.MODE_PRIVATE)

            when (state) {
                TelephonyManager.EXTRA_STATE_RINGING -> {
                    if (call.getString("ringAt", null) == null) {
                        call.edit()
                            .apply {
                                if (number != null) putString("number", number)
                            }
                            .putLong("ringAt", System.currentTimeMillis())
                            .putBoolean("answered", false)
                            .putString("direction", "incoming")
                            .apply()
                    }
                    if (number != null) {
                        showOverlay(context, number)
                    }
                }
                TelephonyManager.EXTRA_STATE_OFFHOOK -> {
                    hideOverlay(context)
                    if (call.getString("number", null) != null) {
                        call.edit().putBoolean("answered", true).apply()
                    } else {
                        // Outgoing call started
                        call.edit()
                            .putString("direction", "outgoing")
                            .putLong("startAt", System.currentTimeMillis())
                            .putBoolean("answered", true)
                            .apply()
                    }
                }
                TelephonyManager.EXTRA_STATE_IDLE -> {
                    hideOverlay(context)
                    val storedNumber = call.getString("number", null)
                    val storedRingAt = call.getLong("ringAt", System.currentTimeMillis())
                    val storedDirection = call.getString("direction", "incoming")
                    call.edit().clear().apply()

                    // Brief delay to allow Android CallLog content provider to complete row write.
                    // goAsync keeps the process alive until the delayed work is done — without it Android
                    // may stop the process right after onReceive returns and the alert never shows.
                    val pending = goAsync()
                    Handler(Looper.getMainLooper()).postDelayed({
                        try {
                            val recent = getRecentCall(context)
                            val finalNumber = (recent?.number?.takeIf { it.isNotEmpty() } ?: storedNumber) ?: return@postDelayed
                            val key = phoneKey(finalNumber) ?: return@postDelayed
                            val lead = lookup(context, key) ?: return@postDelayed

                            val type = recent?.type ?: if (storedDirection == "outgoing") 2 else 1
                            val duration = recent?.duration ?: 0
                            val date = recent?.date ?: storedRingAt
                            val ref = recent?.let { "${it.id}@${it.date}" } ?: "call@$date"
                            val dir = if (type == 2) "outgoing" else "incoming"

                            // The rep declined it (type 5): not a missed call, and nothing to ask about.
                            if (type == 5) return@postDelayed
                            if (type == 3 || (dir == "incoming" && duration == 0)) {
                                alertMissedCall(context, finalNumber, date)
                            } else {
                                alertCompletedCall(context, lead, finalNumber, date, duration, dir, ref)
                                CallLogModule.notifyCallEnded(
                                    mapOf(
                                        "id" to (recent?.id ?: ref),
                                        "externalRef" to ref,
                                        "number" to finalNumber,
                                        "direction" to dir,
                                        "durationSec" to duration,
                                        "startedAt" to date.toDouble(),
                                        "leadId" to lead.optString("leadId"),
                                        "leadName" to lead.optString("name")
                                    )
                                )
                            }
                        } catch (e: Exception) {
                        } finally {
                            pending.finish()
                        }
                    }, 600)
                }
            }
        } catch (e: Exception) {
            // Never crash the app from a phone-state broadcast.
        }
    }

    // ---- Completed-call notification ----

    private fun alertCompletedCall(
        context: Context,
        lead: JSONObject,
        number: String,
        startedAt: Long,
        durationSec: Int,
        direction: String,
        externalRef: String
    ) {
        // Ridhzo is on screen: it asks "How did the call go?" itself — no heads-up on top of that.
        if (appInForeground()) return
        val name = lead.optString("name").ifEmpty { number }
        val leadId = lead.optString("leadId")
        val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        if (!nm.areNotificationsEnabled()) return
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && nm.getNotificationChannel(CHANNEL_ID) == null) {
            nm.createNotificationChannel(NotificationChannel(CHANNEL_ID, "New & assigned leads", NotificationManager.IMPORTANCE_HIGH))
        }

        val durMin = durationSec / 60
        val durSec = durationSec % 60
        val durStr = if (durMin > 0) "${durMin}m ${durSec}s" else "${durSec}s"

        val open = Intent(
            Intent.ACTION_VIEW,
            Uri.parse(if (leadId.isNotEmpty()) "uvchm://student/$leadId?callAction=log&ref=${Uri.encode(externalRef)}&dur=$durationSec&dir=$direction&at=$startedAt" else "uvchm://call-logs"),
        ).setPackage(context.packageName).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)

        val tap = PendingIntent.getActivity(
            context,
            externalRef.hashCode(),
            open,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )

        val builder =
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) Notification.Builder(context, CHANNEL_ID)
            else @Suppress("DEPRECATION") Notification.Builder(context).setPriority(Notification.PRIORITY_HIGH)
        val notification = builder
            .setSmallIcon(smallIcon(context))
            .setContentTitle("Call ended: $name ($durStr)")
            .setContentText("Tap to record outcome, notes & recording")
            .setWhen(startedAt)
            .setShowWhen(true)
            .setAutoCancel(true)
            .setContentIntent(tap)
            .build()
        nm.notify("completed_call", externalRef.hashCode(), notification)
    }

    private fun appInForeground(): Boolean {
        val info = ActivityManager.RunningAppProcessInfo()
        ActivityManager.getMyMemoryState(info)
        return info.importance <= ActivityManager.RunningAppProcessInfo.IMPORTANCE_FOREGROUND
    }

    // ---- Missed-call alert ----

    private fun alertMissedCall(context: Context, number: String, ringAt: Long) {
        val key = phoneKey(number) ?: return
        val lead = lookup(context, key) ?: return
        val name = lead.optString("name").ifEmpty { number }
        val leadId = lead.optString("leadId")

        val nm = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        if (!nm.areNotificationsEnabled()) return
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && nm.getNotificationChannel(CHANNEL_ID) == null) {
            nm.createNotificationChannel(NotificationChannel(CHANNEL_ID, "New & assigned leads", NotificationManager.IMPORTANCE_HIGH))
        }

        val open = Intent(
            Intent.ACTION_VIEW,
            Uri.parse(if (leadId.isNotEmpty()) "uvchm://student/$leadId?compose=missed_call" else "uvchm://notifications"),
        ).setPackage(context.packageName).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        val tap = PendingIntent.getActivity(
            context,
            key.hashCode(),
            open,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
        )

        val builder =
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) Notification.Builder(context, CHANNEL_ID)
            else @Suppress("DEPRECATION") Notification.Builder(context).setPriority(Notification.PRIORITY_HIGH)
        val notification = builder
            .setSmallIcon(smallIcon(context))
            .setContentTitle("Missed call from $name")
            .setContentText(lead.optString("line").ifEmpty { "Tap to reply on WhatsApp or call back" })
            .setCategory(Notification.CATEGORY_MISSED_CALL)
            .setWhen(ringAt)
            .setShowWhen(true)
            .setAutoCancel(true)
            .setContentIntent(tap)
            .build()
        nm.notify("missed_call", key.hashCode(), notification)
        recordAlert(context, key, ringAt)
    }

    private fun lookup(context: Context, key: String): JSONObject? {
        val sealed = context.getSharedPreferences(DIRECTORY, Context.MODE_PRIVATE).getString(DirectoryCrypto.hashKey(key), null) ?: return null
        val raw = DirectoryCrypto.open(sealed) ?: return null
        return try {
            JSONObject(raw)
        } catch (e: Exception) {
            JSONObject().put("name", raw)
        }
    }

    private fun smallIcon(context: Context): Int {
        val id = context.resources.getIdentifier("notification_icon", "drawable", context.packageName)
        return if (id != 0) id else context.applicationInfo.icon
    }

    private fun recordAlert(context: Context, key: String, at: Long) {
        val cutoff = System.currentTimeMillis() - KEEP_ALERTS_MS
        val old = readAlerts(context)
        val kept = JSONArray()
        for (i in 0 until old.length()) {
            val a = old.optJSONObject(i) ?: continue
            if (a.optLong("at") >= cutoff) kept.put(a)
        }
        kept.put(JSONObject().put("key", key).put("at", at))
        context.getSharedPreferences(ALERTS, Context.MODE_PRIVATE).edit().putString("list", kept.toString()).apply()
    }

    // ---- Caller ID pop-up ----

    private fun showOverlay(context: Context, number: String) {
        if (overlayView != null) return
        if (!Settings.canDrawOverlays(context)) return
        val key = phoneKey(number) ?: return
        val lead = lookup(context, key) ?: return

        val windowManager = context.getSystemService(Context.WINDOW_SERVICE) as WindowManager
        val density = context.resources.displayMetrics.density
        fun dp(v: Int) = (v * density).toInt()
        // A compact card near the top — it must not cover the answer/decline controls — that the rep
        // can tap away, and that goes by itself if the call screen outlasts it.
        val params = WindowManager.LayoutParams(
            WindowManager.LayoutParams.WRAP_CONTENT,
            WindowManager.LayoutParams.WRAP_CONTENT,
            WindowManager.LayoutParams.TYPE_APPLICATION_OVERLAY,
            WindowManager.LayoutParams.FLAG_NOT_FOCUSABLE or WindowManager.LayoutParams.FLAG_NOT_TOUCH_MODAL,
            PixelFormat.TRANSLUCENT,
        )
        params.gravity = Gravity.TOP or Gravity.CENTER_HORIZONTAL
        params.y = dp(48)

        val name = lead.optString("name")
        val line = lead.optString("line")
        val view = TextView(context).apply {
            text = if (line.isNotEmpty()) "Ridhzo · $name\n$line" else "Ridhzo · $name"
            background = GradientDrawable().apply {
                setColor(0xEE222222.toInt())
                cornerRadius = dp(16).toFloat()
            }
            setTextColor(0xFFFFFFFF.toInt())
            setPadding(dp(20), dp(12), dp(20), dp(12))
            textSize = 16f
            textAlignment = View.TEXT_ALIGNMENT_CENTER
            maxWidth = context.resources.displayMetrics.widthPixels - dp(32)
            contentDescription = "Incoming call from lead $name. Tap to dismiss."
            setOnClickListener { hideOverlay(context) }
        }

        try {
            windowManager.addView(view, params)
            overlayView = view
            Handler(Looper.getMainLooper()).postDelayed({ if (overlayView === view) hideOverlay(context) }, 20_000)
        } catch (e: Exception) {
        }
    }

    private fun hideOverlay(context: Context) {
        val view = overlayView ?: return
        overlayView = null
        try {
            val windowManager = context.getSystemService(Context.WINDOW_SERVICE) as WindowManager
            windowManager.removeView(view)
        } catch (e: Exception) {
        }
    }
}
