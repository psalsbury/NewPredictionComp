// Replaces Capacitor's template SceneDelegate, which showed a plain CAPBridgeViewController: the app's own plugin
// (and so the widget's sign-in) was never there. Also handles icon shortcuts, the widget's tap and invite links.
import UIKit
import Capacitor

class SceneDelegate: UIResponder, UIWindowSceneDelegate {
    var window: UIWindow?

    // Press and hold the app icon (the list is in Info.plist, see finish_ios.py)
    private static let shortcuts = ["picks": "https://predictioncomp.com/#predict",
                                    "leagues": "https://predictioncomp.com/leagues",
                                    "cup": "https://predictioncomp.com/fa-cup"]

    func scene(_ scene: UIScene, willConnectTo session: UISceneSession, options connectionOptions: UIScene.ConnectionOptions) {
        guard let windowScene = scene as? UIWindowScene else { return }

        window = UIWindow(windowScene: windowScene)
        window?.rootViewController = AppViewController()
        window?.makeKeyAndVisible()

        SceneDelegateProxy.shared.scene(scene, willConnectTo: session, options: connectionOptions)

        if let item = connectionOptions.shortcutItem { open(item) }
        if let url = connectionOptions.urlContexts.first?.url { open(url) }
        if let url = connectionOptions.userActivities.first(where: { $0.activityType == NSUserActivityTypeBrowsingWeb })?.webpageURL { open(url) }
    }

    func scene(_ scene: UIScene, openURLContexts URLContexts: Set<UIOpenURLContext>) {
        SceneDelegateProxy.shared.scene(scene, openURLContexts: URLContexts)
        if let url = URLContexts.first?.url { open(url) }
    }

    func scene(_ scene: UIScene, continue userActivity: NSUserActivity) {
        SceneDelegateProxy.shared.scene(scene, continue: userActivity)
        if userActivity.activityType == NSUserActivityTypeBrowsingWeb, let url = userActivity.webpageURL { open(url) }
    }

    func windowScene(_ windowScene: UIWindowScene, performActionFor shortcutItem: UIApplicationShortcutItem, completionHandler: @escaping (Bool) -> Void) {
        completionHandler(open(shortcutItem))
    }

    @discardableResult
    private func open(_ item: UIApplicationShortcutItem) -> Bool {
        guard let address = SceneDelegate.shortcuts[item.type], let url = URL(string: address) else { return false }
        open(url)
        return true
    }

    private func open(_ url: URL) {
        (window?.rootViewController as? AppViewController)?.openSite(url)
    }
}
