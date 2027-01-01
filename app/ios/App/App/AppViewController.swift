// The app's main view (SceneDelegate and Main.storyboard use this class instead of CAPBridgeViewController) so the
// app's own plugin, WidgetBridge, is available to the website's native.js.
import UIKit
import WebKit
import Capacitor

class AppViewController: CAPBridgeViewController {
    override open func capacitorDidLoad() {
        bridge?.registerPluginInstance(WidgetBridgePlugin())
    }

    /// Opens one of our own pages (an icon shortcut, the widget or an invite link). On a cold start it waits for the
    /// first page to finish, so the two loads don't cancel each other and show the offline page.
    func openSite(_ url: URL, tries: Int = 40) {
        guard url.scheme == "https", url.host == "predictioncomp.com" || url.host == "www.predictioncomp.com" else { return }
        if let web = webView, web.url != nil, !web.isLoading {
            web.load(URLRequest(url: url))
        } else if tries > 0 {
            DispatchQueue.main.asyncAfter(deadline: .now() + 0.25) { [weak self] in self?.openSite(url, tries: tries - 1) }
        }
    }
}
