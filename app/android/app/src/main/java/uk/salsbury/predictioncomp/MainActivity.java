package uk.salsbury.predictioncomp;

import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(WidgetBridgePlugin.class); // before super: the bridge is built there
        super.onCreate(savedInstanceState);
        // Keep text at the size the site was designed for (the phone font-size setting would otherwise scale it).
        getBridge().getWebView().getSettings().setTextZoom(100);
        // Not when Android rebuilds the screen or reopens the app from Recents: that would repeat an old link.
        boolean fromRecents = (getIntent().getFlags() & Intent.FLAG_ACTIVITY_LAUNCHED_FROM_HISTORY) != 0;
        if (savedInstanceState == null && !fromRecents) openLink(getIntent());
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        openLink(intent);
    }

    /** Opens a predictioncomp.com link (an invite, a shared league) or a home screen shortcut in the app. */
    private void openLink(Intent intent) {
        Uri link = intent == null ? null : intent.getData();
        if (link == null || getBridge() == null || !Intent.ACTION_VIEW.equals(intent.getAction())) return;
        if (!"https".equals(link.getScheme()) || !"predictioncomp.com".equals(link.getHost())) return;
        getBridge().getWebView().loadUrl(link.toString());
    }
}
