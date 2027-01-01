package uk.salsbury.predictioncomp;

import android.app.PendingIntent;
import android.appwidget.AppWidgetManager;
import android.appwidget.AppWidgetProvider;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.net.Uri;
import android.view.View;
import android.widget.RemoteViews;
import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;
import org.json.JSONObject;

/** Home screen widget: the next matchweek, missing picks and league place (the Android twin of PCWidget.swift). */
public class PCWidget extends AppWidgetProvider {
    private static final String PREFS = "pcwidget";

    static String token(Context c) {
        return c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString("token", "");
    }

    static void saveToken(Context c, String token) {
        c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putString("token", token).apply();
    }

    static void refreshAll(Context c) {
        int[] ids = AppWidgetManager.getInstance(c).getAppWidgetIds(new ComponentName(c, PCWidget.class));
        if (ids.length == 0) return;
        Intent i = new Intent(c, PCWidget.class).setAction(AppWidgetManager.ACTION_APPWIDGET_UPDATE);
        i.putExtra(AppWidgetManager.EXTRA_APPWIDGET_IDS, ids);
        c.sendBroadcast(i);
    }

    @Override
    public void onUpdate(Context context, AppWidgetManager manager, int[] ids) {
        final Context c = context.getApplicationContext();
        final PendingResult pending = goAsync();
        new Thread(() -> {
            try {
                JSONObject data = load(c);
                // Keep what is on screen if the phone is offline; only a brand new widget shows the fallback.
                SharedPreferences prefs = c.getSharedPreferences(PREFS, Context.MODE_PRIVATE);
                if (data != null) prefs.edit().putString("last", data.toString()).apply();
                else data = new JSONObject(prefs.getString("last", "{}"));
                RemoteViews views = render(c, data);
                for (int id : ids) manager.updateAppWidget(id, views);
            } catch (Exception ignored) {
            } finally {
                pending.finish();
            }
        }).start();
    }

    private static JSONObject load(Context c) {
        HttpURLConnection h = null;
        try {
            String url = "https://predictioncomp.com/?api=widget&wt=" + Uri.encode(token(c));
            h = (HttpURLConnection) new URL(url).openConnection();
            h.setConnectTimeout(8000);
            h.setReadTimeout(8000);
            h.setUseCaches(false);
            if (h.getResponseCode() != 200) return null;
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            try (InputStream in = h.getInputStream()) {
                byte[] buf = new byte[4096];
                for (int n; (n = in.read(buf)) > 0; ) out.write(buf, 0, n);
            }
            JSONObject o = new JSONObject(out.toString("UTF-8"));
            return o.optBoolean("ok") ? o : null;
        } catch (Exception e) {
            return null;
        } finally {
            if (h != null) h.disconnect();
        }
    }

    private static RemoteViews render(Context c, JSONObject d) {
        RemoteViews v = new RemoteViews(c.getPackageName(), R.layout.widget_pc);
        Intent open = new Intent(Intent.ACTION_VIEW, Uri.parse("https://predictioncomp.com/#predict"), c, MainActivity.class);
        v.setOnClickPendingIntent(R.id.widget_root, PendingIntent.getActivity(c, 0, open,
                PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE));

        boolean signedIn = d.optBoolean("signed_in");
        JSONObject next = d.optJSONObject("next");
        JSONObject league = d.optJSONObject("league");
        String title = "PredictionComp", status = "Open the app to load your picks", lock = "", place = "";
        if (next != null) {
            title = "Matchweek " + next.optInt("gameweek");
            int missing = next.optInt("missing");
            if (!signedIn) status = "Sign in to see your picks";
            else if (missing == 0) status = "All picks in \u2713";
            else status = missing + " of " + next.optInt("total") + " picks missing";
            if (signedIn && missing > 0) lock = when("Locks ", next.isNull("next_missing") ? next.optString("first_kickoff") : next.optString("next_missing"));
            else lock = when("Kick-off ", next.optString("first_kickoff"));
        } else if (d.has("signed_in")) {
            status = "No matches in the next three weeks";
        }
        if (league != null) {
            int move = league.optInt("movement");
            place = ordinal(league.optInt("position")) + " of " + league.optInt("of") + " \u00b7 " + league.optString("name")
                    + " \u00b7 " + league.optInt("points") + " pts"
                    + (move > 0 ? " \u2191" + move : move < 0 ? " \u2193" + (-move) : "");
        }
        v.setTextViewText(R.id.widget_title, title);
        v.setTextViewText(R.id.widget_status, status);
        v.setTextViewText(R.id.widget_lock, lock);
        v.setViewVisibility(R.id.widget_lock, lock.isEmpty() ? View.GONE : View.VISIBLE);
        v.setTextViewText(R.id.widget_league, place);
        v.setViewVisibility(R.id.widget_league, place.isEmpty() ? View.GONE : View.VISIBLE);
        return v;
    }

    private static String when(String label, String iso) {
        try {
            SimpleDateFormat in = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.UK);
            in.setTimeZone(TimeZone.getTimeZone("UTC")); // the server sends UTC
            Date d = in.parse(iso.substring(0, 19));
            return label + new SimpleDateFormat("EEE d MMM HH:mm", Locale.UK).format(d);
        } catch (Exception e) {
            return "";
        }
    }

    private static String ordinal(int n) {
        String s = (n % 100 >= 11 && n % 100 <= 13) ? "th" : n % 10 == 1 ? "st" : n % 10 == 2 ? "nd" : n % 10 == 3 ? "rd" : "th";
        return n + s;
    }
}
