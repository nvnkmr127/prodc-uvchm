package expo.modules.calllog

import android.Manifest
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.media.MediaPlayer
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.os.Handler
import android.os.Looper
import android.provider.CallLog
import android.provider.MediaStore
import android.provider.Settings
import android.util.Log
import android.view.WindowManager
import expo.modules.kotlin.exception.Exceptions
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition
import java.io.File

class CallLogModule : Module() {
  companion object {
    var instance: CallLogModule? = null

    fun notifyCallEnded(callData: Map<String, Any>) {
      instance?.sendEvent("onCallEnded", callData)
    }
  }

  private var mediaPlayer: MediaPlayer? = null
  private var currentRecordingUri: String = ""
  private var isPaused: Boolean = false
  private val progressHandler = Handler(Looper.getMainLooper())
  private var progressRunnable: Runnable? = null

  private fun startProgressUpdates() {
    stopProgressUpdates()
    progressRunnable = object : Runnable {
      override fun run() {
        try {
          val player = mediaPlayer
          if (player != null && player.isPlaying) {
            sendEvent(
              "onPlaybackStatusUpdate",
              mapOf(
                "isPlaying" to true,
                "isPaused" to false,
                "positionMs" to player.currentPosition,
                "durationMs" to player.duration,
                "currentUri" to currentRecordingUri
              )
            )
            progressHandler.postDelayed(this, 150)
          }
        } catch (e: Exception) {
        }
      }
    }
    progressHandler.post(progressRunnable!!)
  }

  private fun stopProgressUpdates() {
    progressRunnable?.let { progressHandler.removeCallbacks(it) }
    progressRunnable = null
  }

  private fun isExcludedAudio(name: String, path: String = ""): Boolean {
    val n = name.lowercase().trim()
    val p = path.lowercase()
    if (n.startsWith("voice memo") || n.startsWith("voicememo")) return true
    if (n.startsWith("aud-") || n.startsWith("ptt-")) return true
    if (p.contains("/ringtones/") || p.contains("/alarms/") || p.contains("/notifications/") || p.contains("/podcasts/")) return true
    if (p.contains("/myaudioeditor/") || p.contains("/whatsapp/")) return true
    if (n.contains("sensongs") || n.contains("naasongs") || n.contains("isongs")) return true
    if (n.contains("full video song") || n.contains("apple_sms") || n.contains("ringtone") || n.contains("mobcup")) return true
    return false
  }

  private fun isCallRecordingCandidate(name: String, path: String = "", isRecordingFlag: Int = 0): Boolean {
    if (isExcludedAudio(name, path)) return false
    if (isRecordingFlag == 1) return true
    val n = name.lowercase()
    val p = path.lowercase()
    if (n.contains("call") || n.contains("phone_rec") || n.contains("callrec") || n.contains("telecom")) return true
    if (n.contains("standard recording") || n.contains("standard_recording") || n.contains("recording") || n.contains("record") || n.contains("voice")) return true
    if (p.contains("recordings") || p.contains("call recordings") || p.contains("call_rec") || p.contains("callrecordings") ||
        p.contains("/recordings/call") || p.contains("/music/recordings") ||
        p.contains("com.oplus.callrecorder") || p.contains("com.coloros.soundrecorder") || p.contains("com.google.android.dialer")) return true
    // Has a distinct 10-digit number token (e.g. 9618926085_20261112.mp3)
    val tokens = name.split(Regex("[^0-9]+")).filter { it.isNotEmpty() }
    if (tokens.any { it.length == 10 || (it.length == 12 && it.startsWith("91")) }) return true
    return false
  }

  private fun matchesPhoneNumber(fileName: String, number: String): Boolean {
    val rawDigits = number.filter { it.isDigit() }
    if (rawDigits.length < 7) return false
    val last10 = if (rawDigits.length >= 10) rawDigits.takeLast(10) else rawDigits
    val tokens = fileName.split(Regex("[^0-9]+")).filter { it.isNotEmpty() }
    for (t in tokens) {
      if (t == rawDigits || t == last10 || (rawDigits.length >= 10 && t == "91$last10")) {
        return true
      }
    }
    return false
  }

  private fun matchesContactName(fileName: String, contactName: String): Boolean {
    if (contactName.isBlank()) return false
    val words = contactName.split(Regex("[^\\p{L}\\p{N}]+")).filter { it.length >= 3 }
    val fLower = fileName.lowercase()
    for (w in words) {
      val regex = Regex("(^|[^a-z0-9])${Regex.escape(w.lowercase())}([^a-z0-9]|$)", RegexOption.IGNORE_CASE)
      if (regex.containsMatchIn(fLower)) return true
    }
    return false
  }

  private fun isDedicatedCallDirectory(path: String): Boolean {
    val p = path.lowercase()
    return p.contains("call recordings") || p.contains("callrecordings") ||
           p.contains("/recordings/call") || p.contains("/call_rec") ||
           p.contains("com.oplus.callrecorder") || p.contains("com.google.android.dialer")
  }

  private fun isAudioFile(name: String, mime: String? = null): Boolean {
    val n = name.lowercase()
    val m = mime?.lowercase() ?: ""
    if (m.startsWith("audio/")) return true
    return n.endsWith(".m4a") || n.endsWith(".mp3") || n.endsWith(".amr") ||
      n.endsWith(".3gp") || n.endsWith(".3gpp") || n.endsWith(".wav") ||
      n.endsWith(".aac") || n.endsWith(".opus") || n.endsWith(".ogg") ||
      n.endsWith(".awb")
  }

  private fun getCandidateDirectories(): List<File> {
    val dirs = mutableListOf<File>()
    val ext = Environment.getExternalStorageDirectory()

    val paths = listOf(
      "Music/Recordings/Standard Recordings",
      "Music/Recordings/Call Recordings",
      "Music/Recordings/Call",
      "Music/Recordings",
      "Recordings/Standard Recordings",
      "Recordings/Call Recordings",
      "Recordings/Call",
      "Recordings/Calls",
      "Recordings/Voice",
      "Recordings",
      "CallRecordings",
      "Call Recordings",
      "Sounds/CallRecordings",
      "Sounds",
      "Voice Recorder",
      "VoiceRecorder",
      "MIUI/sound_recorder/call_rec",
      "MIUI/sound_recorder",
      "Record/Call",
      "Record",
      "PhoneRecord",
      "Download/Recordings",
      "Download/Call Recordings",
      "Download/Nearby Share",
      "Download/Quick Share",
      "Download",
      "Android/data/com.oplus.callrecorder/files",
      "Android/data/com.coloros.soundrecorder/files",
      "Android/data/com.splendapps.voicerec/files/Recordings",
      "Android/data/com.google.android.dialer/files"
    )
    for (p in paths) {
      dirs.add(File(ext, p))
    }

    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
      dirs.add(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_RECORDINGS))
      dirs.add(File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_RECORDINGS), "Call Recordings"))
      dirs.add(File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_RECORDINGS), "Call"))
      dirs.add(File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_RECORDINGS), "Standard Recordings"))
    }
    dirs.add(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_MUSIC))
    dirs.add(File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_MUSIC), "Recordings"))
    dirs.add(File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_MUSIC), "Recordings/Standard Recordings"))
    dirs.add(File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_MUSIC), "Recordings/Call Recordings"))
    dirs.add(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS))

    // Expand to any subdirectories 1 level down
    val expanded = mutableListOf<File>()
    val seen = mutableSetOf<String>()
    for (d in dirs) {
      if (d.exists() && d.isDirectory) {
        val path = d.absolutePath
        if (seen.add(path)) {
          expanded.add(d)
        }
        val subDirs = d.listFiles { f -> f.isDirectory }
        if (subDirs != null) {
          for (sub in subDirs) {
            if (seen.add(sub.absolutePath)) {
              expanded.add(sub)
            }
          }
        }
      }
    }
    return expanded
  }

  override fun definition() = ModuleDefinition {
    Name("CallLog")

    Events("onCallEnded", "onPlaybackStatusUpdate")

    OnCreate {
      instance = this@CallLogModule
    }

    OnDestroy {
      if (instance == this@CallLogModule) {
        instance = null
      }
      try {
        stopProgressUpdates()
        mediaPlayer?.release()
        mediaPlayer = null
      } catch (e: Exception) {
      }
    }

    // Calls at or after `sinceMs` (epoch ms), oldest first, at most `limit` — page by passing the
    // last call's date + 1 as the next `sinceMs`.
    AsyncFunction("getCallsSince") { sinceMs: Double, limit: Int ->
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      val calls = mutableListOf<Map<String, Any>>()
      if (context.checkSelfPermission(Manifest.permission.READ_CALL_LOG) != PackageManager.PERMISSION_GRANTED) {
        return@AsyncFunction calls
      }
      val projection = arrayOf(
        CallLog.Calls._ID,
        CallLog.Calls.NUMBER,
        CallLog.Calls.TYPE,
        CallLog.Calls.DATE,
        CallLog.Calls.DURATION,
        CallLog.Calls.CACHED_NAME
      )
      context.contentResolver.query(
        CallLog.Calls.CONTENT_URI,
        projection,
        "${CallLog.Calls.DATE} >= ?",
        arrayOf(sinceMs.toLong().toString()),
        "${CallLog.Calls.DATE} ASC"
      )?.use { c ->
        val nameCol = c.getColumnIndex(CallLog.Calls.CACHED_NAME)
        while (calls.size < limit && c.moveToNext()) {
          val cachedName = if (nameCol >= 0) c.getString(nameCol) ?: "" else ""
          calls.add(
            mapOf(
              "id" to c.getLong(0).toString(),
              "number" to (c.getString(1) ?: ""),
              "type" to c.getInt(2),
              "date" to c.getLong(3).toDouble(),
              "duration" to c.getLong(4).toInt(),
              "name" to cachedName
            )
          )
        }
      }
      calls
    }

    // Most recent calls first (DESC), up to `limit` calls
    AsyncFunction("getRecentCalls") { limit: Int ->
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      val calls = mutableListOf<Map<String, Any>>()
      if (context.checkSelfPermission(Manifest.permission.READ_CALL_LOG) != PackageManager.PERMISSION_GRANTED) {
        return@AsyncFunction calls
      }
      val projection = arrayOf(
        CallLog.Calls._ID,
        CallLog.Calls.NUMBER,
        CallLog.Calls.TYPE,
        CallLog.Calls.DATE,
        CallLog.Calls.DURATION,
        CallLog.Calls.CACHED_NAME
      )
      context.contentResolver.query(
        CallLog.Calls.CONTENT_URI,
        projection,
        null,
        null,
        "${CallLog.Calls.DATE} DESC"
      )?.use { c ->
        val nameCol = c.getColumnIndex(CallLog.Calls.CACHED_NAME)
        while (calls.size < limit && c.moveToNext()) {
          val cachedName = if (nameCol >= 0) c.getString(nameCol) ?: "" else ""
          calls.add(
            mapOf(
              "id" to c.getLong(0).toString(),
              "number" to (c.getString(1) ?: ""),
              "type" to c.getInt(2),
              "date" to c.getLong(3).toDouble(),
              "duration" to c.getLong(4).toInt(),
              "name" to cachedName
            )
          )
        }
      }
      calls
    }

    // Caller ID shows as a pop-up over the incoming-call screen, which needs "Display over other
    // apps" — a special permission the user grants in system settings, not via a runtime prompt.
    // Privacy screen: hides the app from screenshots, screen recording and the recent-apps thumbnail.
    Function("setSecure") { enabled: Boolean ->
      val activity = appContext.currentActivity ?: return@Function
      activity.runOnUiThread {
        if (enabled) activity.window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        else activity.window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
      }
    }

    Function("canDrawOverlays") {
      val context = appContext.reactContext
      context != null && Settings.canDrawOverlays(context)
    }

    Function("openOverlaySettings") {
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      val intent = Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION, Uri.parse("package:${context.packageName}"))
        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
      context.startActivity(intent)
    }

    // Missed calls from leads this phone already alerted about (CallerIdReceiver): [{key, at}] from the
    // last 2 days. Call sync marks those calls so the server doesn't push the same alert again.
    Function("getMissedAlerts") {
      val context = appContext.reactContext ?: return@Function emptyList<Map<String, Any>>()
      val list = CallerIdReceiver.readAlerts(context)
      (0 until list.length()).mapNotNull { i ->
        list.optJSONObject(i)?.let { mapOf("key" to it.optString("key"), "at" to it.optLong("at").toDouble()) }
      }
    }

    Function("syncLeadsDirectory") { leads: Map<String, String> ->
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      val prefs = context.getSharedPreferences(CallerIdReceiver.DIRECTORY, Context.MODE_PRIVATE)
      prefs.edit().apply {
        clear()
        leads.forEach { (phoneKey, label) ->
          putString(DirectoryCrypto.hashKey(phoneKey), DirectoryCrypto.seal(label))
        }
        apply()
      }
    }

    // Find recordings on the device that match a call by number and/or start timestamp.
    AsyncFunction("findRecordingsForCall") { number: String, dateMs: Double, durationSec: Int, contactName: String? ->
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      val results = mutableListOf<Map<String, Any>>()
      val seenNames = mutableSetOf<String>()

      val callTime = if (dateMs > 0 && dateMs < 10_000_000_000.0) (dateMs * 1000).toLong() else dateMs.toLong()
      val callEndTime = callTime + Math.max(0, durationSec * 1000L)
      // Call recordings are saved between call start and a few minutes after call ends
      val minTime = callTime - 60_000L
      val maxTime = callEndTime + 120_000L

      val mediaUri = MediaStore.Audio.Media.EXTERNAL_CONTENT_URI
      val projList = mutableListOf(
        MediaStore.Audio.Media._ID,
        MediaStore.Audio.Media.DISPLAY_NAME,
        MediaStore.Audio.Media.DATE_ADDED,
        MediaStore.Audio.Media.DATE_MODIFIED,
        MediaStore.Audio.Media.DURATION,
        MediaStore.Audio.Media.SIZE,
        MediaStore.Audio.Media.MIME_TYPE,
        MediaStore.Audio.Media.DATA
      )
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        projList.add(MediaStore.Audio.Media.RELATIVE_PATH)
        projList.add(MediaStore.Audio.Media.IS_RECORDING)
      }
      val projection = projList.toTypedArray()

      try {
        val windowMs = 24 * 60 * 60 * 1000L // 24 hours window for phone/name token queries
        context.contentResolver.query(
          mediaUri,
          projection,
          "(${MediaStore.Audio.Media.DATE_MODIFIED} BETWEEN ? AND ?) OR (${MediaStore.Audio.Media.DATE_ADDED} BETWEEN ? AND ?)",
          arrayOf(
            ((callTime - windowMs) / 1000).toString(),
            ((callEndTime + windowMs) / 1000).toString(),
            ((callTime - windowMs) / 1000).toString(),
            ((callEndTime + windowMs) / 1000).toString()
          ),
          "${MediaStore.Audio.Media.DATE_MODIFIED} DESC"
        )?.use { c ->
          val idCol = c.getColumnIndex(MediaStore.Audio.Media._ID)
          val nameCol = c.getColumnIndex(MediaStore.Audio.Media.DISPLAY_NAME)
          val addedCol = c.getColumnIndex(MediaStore.Audio.Media.DATE_ADDED)
          val modCol = c.getColumnIndex(MediaStore.Audio.Media.DATE_MODIFIED)
          val durCol = c.getColumnIndex(MediaStore.Audio.Media.DURATION)
          val sizeCol = c.getColumnIndex(MediaStore.Audio.Media.SIZE)
          val mimeCol = c.getColumnIndex(MediaStore.Audio.Media.MIME_TYPE)
          val dataCol = c.getColumnIndex(MediaStore.Audio.Media.DATA)
          val relPathCol = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) c.getColumnIndex(MediaStore.Audio.Media.RELATIVE_PATH) else -1
          val isRecCol = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) c.getColumnIndex(MediaStore.Audio.Media.IS_RECORDING) else -1

          while (c.moveToNext() && results.size < 5) {
            val id = c.getLong(idCol)
            val name = if (nameCol >= 0) c.getString(nameCol) ?: "" else ""
            val addedSec = if (addedCol >= 0) c.getLong(addedCol) else 0L
            val modSec = if (modCol >= 0) c.getLong(modCol) else 0L
            val fileTimeMs = (if (modSec > 0) modSec else addedSec) * 1000L
            val fileDurMs = if (durCol >= 0) c.getLong(durCol) else 0L
            val size = if (sizeCol >= 0) c.getLong(sizeCol) else 0L
            val mime = if (mimeCol >= 0) c.getString(mimeCol) ?: "audio/mpeg" else "audio/mpeg"
            val data = if (dataCol >= 0) c.getString(dataCol) ?: "" else ""
            val relPath = if (relPathCol >= 0) c.getString(relPathCol) ?: "" else ""
            val isRec = if (isRecCol >= 0) c.getInt(isRecCol) else 0
            val fullPath = "$relPath/$data"

            if (isExcludedAudio(name, fullPath)) continue
            if (!isAudioFile(name, mime)) continue

            val matchesNum = matchesPhoneNumber(name, number)
            val matchesName = matchesContactName(name, contactName ?: "")
            val inCallDir = isDedicatedCallDirectory(fullPath)
            val matchesTime = fileTimeMs in minTime..maxTime
            val durValid = (durationSec <= 0) || (fileDurMs <= (durationSec * 1000L + 30_000L))

            // Only match if:
            // 1. Phone number is in the file name
            // 2. OR Contact name is in the file name and within close time
            // 3. OR In dedicated call recording directory and time matches call
            if (matchesNum || (matchesName && matchesTime) || (inCallDir && matchesTime && durValid)) {
              seenNames.add(name)
              val contentUri = Uri.withAppendedPath(mediaUri, id.toString()).toString()
              results.add(
                mapOf(
                  "id" to id.toString(),
                  "name" to name,
                  "uri" to contentUri,
                  "duration" to (fileDurMs / 1000).toInt(),
                  "date" to fileTimeMs.toDouble(),
                  "size" to size,
                  "mimeType" to mime
                )
              )
            }
          }
        }
      } catch (e: Exception) {
        Log.w("CallLogModule", "findRecordings MediaStore error: ${e.message}")
      }

      // Check standard device folders directly as fallback
      if (results.isEmpty()) {
        try {
          val candidateDirs = getCandidateDirectories()
          for (dir in candidateDirs) {
            val files = dir.listFiles() ?: continue
            for (f in files) {
              if (!f.isFile) continue
              val fname = f.name
              if (fname in seenNames) continue
              if (isExcludedAudio(fname, f.absolutePath)) continue
              if (!isAudioFile(fname)) continue

              val ftime = f.lastModified()
              val matchesNum = matchesPhoneNumber(fname, number)
              val matchesName = matchesContactName(fname, contactName ?: "")
              val inCallDir = isDedicatedCallDirectory(f.absolutePath)
              val matchesTime = ftime in minTime..maxTime

              if (matchesNum || (matchesName && matchesTime) || (inCallDir && matchesTime)) {
                seenNames.add(fname)
                results.add(
                  mapOf(
                    "id" to f.absolutePath,
                    "name" to fname,
                    "uri" to Uri.fromFile(f).toString(),
                    "duration" to durationSec,
                    "date" to ftime.toDouble(),
                    "size" to f.length(),
                    "mimeType" to "audio/mpeg"
                  )
                )
                if (results.size >= 5) break
              }
            }
            if (results.isNotEmpty()) break
          }
        } catch (e: Exception) {
          Log.w("CallLogModule", "findRecordings File error: ${e.message}")
        }
      }

      results
    }

    // Get all recent audio recordings on the device
    AsyncFunction("getCallRecordings") { sinceMs: Double, limit: Int ->
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      val results = mutableListOf<Map<String, Any>>()
      val seenNames = mutableSetOf<String>()
      val mediaUri = MediaStore.Audio.Media.EXTERNAL_CONTENT_URI

      val projList = mutableListOf(
        MediaStore.Audio.Media._ID,
        MediaStore.Audio.Media.DISPLAY_NAME,
        MediaStore.Audio.Media.DATE_ADDED,
        MediaStore.Audio.Media.DATE_MODIFIED,
        MediaStore.Audio.Media.DURATION,
        MediaStore.Audio.Media.SIZE,
        MediaStore.Audio.Media.MIME_TYPE,
        MediaStore.Audio.Media.DATA
      )
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        projList.add(MediaStore.Audio.Media.RELATIVE_PATH)
        projList.add(MediaStore.Audio.Media.IS_RECORDING)
      }
      val projection = projList.toTypedArray()

      val sinceSec = if (sinceMs > 0) (sinceMs / 1000).toLong() else 0L

      try {
        val selection = if (sinceSec > 0) {
          "(${MediaStore.Audio.Media.DATE_MODIFIED} >= ? OR ${MediaStore.Audio.Media.DATE_ADDED} >= ?)"
        } else null
        val selectionArgs = if (sinceSec > 0) arrayOf(sinceSec.toString(), sinceSec.toString()) else null

        context.contentResolver.query(
          mediaUri,
          projection,
          selection,
          selectionArgs,
          "${MediaStore.Audio.Media.DATE_MODIFIED} DESC"
        )?.use { c ->
          val idCol = c.getColumnIndex(MediaStore.Audio.Media._ID)
          val nameCol = c.getColumnIndex(MediaStore.Audio.Media.DISPLAY_NAME)
          val addedCol = c.getColumnIndex(MediaStore.Audio.Media.DATE_ADDED)
          val modCol = c.getColumnIndex(MediaStore.Audio.Media.DATE_MODIFIED)
          val durCol = c.getColumnIndex(MediaStore.Audio.Media.DURATION)
          val sizeCol = c.getColumnIndex(MediaStore.Audio.Media.SIZE)
          val mimeCol = c.getColumnIndex(MediaStore.Audio.Media.MIME_TYPE)
          val dataCol = c.getColumnIndex(MediaStore.Audio.Media.DATA)
          val relPathCol = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) c.getColumnIndex(MediaStore.Audio.Media.RELATIVE_PATH) else -1
          val isRecCol = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) c.getColumnIndex(MediaStore.Audio.Media.IS_RECORDING) else -1

          while (results.size < limit && c.moveToNext()) {
            val id = c.getLong(idCol)
            val name = if (nameCol >= 0) c.getString(nameCol) ?: "" else ""
            val addedSec = if (addedCol >= 0) c.getLong(addedCol) else 0L
            val modSec = if (modCol >= 0) c.getLong(modCol) else 0L
            val fileTimeMs = (if (modSec > 0) modSec else addedSec) * 1000L
            val dur = if (durCol >= 0) c.getLong(durCol) else 0L
            val size = if (sizeCol >= 0) c.getLong(sizeCol) else 0L
            val mime = if (mimeCol >= 0) c.getString(mimeCol) ?: "audio/mpeg" else "audio/mpeg"
            val data = if (dataCol >= 0) c.getString(dataCol) ?: "" else ""
            val relPath = if (relPathCol >= 0) c.getString(relPathCol) ?: "" else ""
            val isRec = if (isRecCol >= 0) c.getInt(isRecCol) else 0

            val fullPath = "$relPath/$data"
            if (isExcludedAudio(name, fullPath)) continue
            if (!isAudioFile(name, mime)) continue

            if (isCallRecordingCandidate(name, fullPath, isRec)) {
              seenNames.add(name)
              results.add(
                mapOf(
                  "id" to id.toString(),
                  "name" to name,
                  "uri" to Uri.withAppendedPath(mediaUri, id.toString()).toString(),
                  "duration" to (dur / 1000).toInt(),
                  "date" to fileTimeMs.toDouble(),
                  "size" to size,
                  "mimeType" to mime
                )
              )
            }
          }
        }
      } catch (e: Exception) {
        Log.w("CallLogModule", "MediaStore query error: ${e.message}")
      }

      // Check candidate directories directly as well
      try {
        val candidateDirs = getCandidateDirectories()
        for (dir in candidateDirs) {
          val files = dir.listFiles() ?: continue
          for (f in files) {
            if (!f.isFile) continue
            val fname = f.name
            if (fname in seenNames) continue
            if (isExcludedAudio(fname, f.absolutePath)) continue
            if (!isAudioFile(fname)) continue

            val ftime = f.lastModified()
            if (sinceMs > 0 && ftime < sinceMs) continue

            if (isCallRecordingCandidate(fname, f.absolutePath, 0)) {
              seenNames.add(fname)
              results.add(
                mapOf(
                  "id" to f.absolutePath,
                  "name" to fname,
                  "uri" to Uri.fromFile(f).toString(),
                  "duration" to 0,
                  "date" to ftime.toDouble(),
                  "size" to f.length(),
                  "mimeType" to "audio/mpeg"
                )
              )
              if (results.size >= limit) break
            }
          }
          if (results.size >= limit) break
        }
      } catch (e: Exception) {
        Log.w("CallLogModule", "Candidate dir scan error: ${e.message}")
      }

      results
    }

    // Audio Playback
    AsyncFunction("playRecording") { uriString: String ->
      val context = appContext.reactContext ?: throw Exceptions.ReactContextLost()
      try {
        // If already playing this exact URI, no-op
        if (mediaPlayer?.isPlaying == true && currentRecordingUri == uriString) {
          return@AsyncFunction true
        }

        // If paused on this exact URI, resume smoothly from current position
        if (mediaPlayer != null && currentRecordingUri == uriString && isPaused) {
          mediaPlayer?.start()
          isPaused = false
          startProgressUpdates()
          sendEvent(
            "onPlaybackStatusUpdate",
            mapOf(
              "isPlaying" to true,
              "isPaused" to false,
              "positionMs" to (mediaPlayer?.currentPosition ?: 0),
              "durationMs" to (mediaPlayer?.duration ?: 0),
              "currentUri" to currentRecordingUri
            )
          )
          return@AsyncFunction true
        }

        // Fresh or switched recording: initialize player
        stopProgressUpdates()
        if (mediaPlayer == null) {
          mediaPlayer = MediaPlayer()
        } else {
          mediaPlayer?.reset()
        }

        val uri = Uri.parse(uriString)
        if (uriString.startsWith("content://") || uriString.startsWith("file://")) {
          mediaPlayer?.setDataSource(context, uri)
        } else {
          mediaPlayer?.setDataSource(uriString)
        }
        currentRecordingUri = uriString
        isPaused = false

        mediaPlayer?.setOnCompletionListener {
          stopProgressUpdates()
          isPaused = false
          sendEvent(
            "onPlaybackStatusUpdate",
            mapOf(
              "isPlaying" to false,
              "isPaused" to false,
              "positionMs" to 0,
              "durationMs" to (mediaPlayer?.duration ?: 0),
              "currentUri" to currentRecordingUri
            )
          )
        }

        mediaPlayer?.setOnErrorListener { _, _, _ ->
          stopProgressUpdates()
          isPaused = false
          sendEvent(
            "onPlaybackStatusUpdate",
            mapOf(
              "isPlaying" to false,
              "isPaused" to false,
              "positionMs" to 0,
              "durationMs" to 0,
              "currentUri" to currentRecordingUri
            )
          )
          true
        }

        mediaPlayer?.prepare()
        mediaPlayer?.start()
        startProgressUpdates()
        sendEvent(
          "onPlaybackStatusUpdate",
          mapOf(
            "isPlaying" to true,
            "isPaused" to false,
            "positionMs" to 0,
            "durationMs" to (mediaPlayer?.duration ?: 0),
            "currentUri" to currentRecordingUri
          )
        )
        true
      } catch (e: Exception) {
        Log.e("CallLogModule", "playRecording error: ${e.message}", e)
        stopProgressUpdates()
        isPaused = false
        false
      }
    }

    Function("pauseRecording") {
      try {
        if (mediaPlayer?.isPlaying == true) {
          mediaPlayer?.pause()
          isPaused = true
          stopProgressUpdates()
          sendEvent(
            "onPlaybackStatusUpdate",
            mapOf(
              "isPlaying" to false,
              "isPaused" to true,
              "positionMs" to (mediaPlayer?.currentPosition ?: 0),
              "durationMs" to (mediaPlayer?.duration ?: 0),
              "currentUri" to currentRecordingUri
            )
          )
          return@Function true
        }
        false
      } catch (e: Exception) {
        false
      }
    }

    Function("stopRecording") {
      try {
        stopProgressUpdates()
        isPaused = false
        mediaPlayer?.stop()
        mediaPlayer?.reset()
        sendEvent(
          "onPlaybackStatusUpdate",
          mapOf(
            "isPlaying" to false,
            "isPaused" to false,
            "positionMs" to 0,
            "durationMs" to 0,
            "currentUri" to ""
          )
        )
        currentRecordingUri = ""
        true
      } catch (e: Exception) {
        false
      }
    }

    Function("getPlaybackStatus") {
      mapOf(
        "isPlaying" to (mediaPlayer?.isPlaying == true),
        "isPaused" to isPaused,
        "positionMs" to (mediaPlayer?.currentPosition ?: 0),
        "durationMs" to (mediaPlayer?.duration ?: 0),
        "currentUri" to currentRecordingUri
      )
    }
  }
}
