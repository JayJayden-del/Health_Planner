import SwiftUI
#if DEBUG
import Security
#endif
import UIKit
import WebKit

enum PageLoadState {
    case loading
    case ready
    case failed
}

struct WebsiteView: UIViewRepresentable {
    let url: URL
    @Binding var loadState: PageLoadState

    func makeCoordinator() -> Coordinator {
        Coordinator(websiteURL: url, loadState: $loadState)
    }

    func makeUIView(context: Context) -> WKWebView {
        let webView = WKWebView(frame: .zero, configuration: WKWebViewConfiguration())
        webView.navigationDelegate = context.coordinator
        webView.allowsBackForwardNavigationGestures = true
        webView.load(URLRequest(url: url, timeoutInterval: 20))
        return webView
    }

    func updateUIView(_ webView: WKWebView, context: Context) {}

    final class Coordinator: NSObject, WKNavigationDelegate {
        let websiteURL: URL
        @Binding var loadState: PageLoadState

        init(websiteURL: URL, loadState: Binding<PageLoadState>) {
            self.websiteURL = websiteURL
            self._loadState = loadState
        }

        func webView(
            _ webView: WKWebView,
            decidePolicyFor action: WKNavigationAction,
            decisionHandler: @escaping (WKNavigationActionPolicy) -> Void
        ) {
            guard let destination = action.request.url else {
                decisionHandler(.cancel)
                return
            }

            if action.targetFrame?.isMainFrame == false {
                decisionHandler(.allow)
                return
            }

            if isWebsiteOrigin(destination) {
                if action.targetFrame == nil {
                    decisionHandler(.cancel)
                    webView.load(action.request)
                } else {
                    decisionHandler(.allow)
                }
                return
            }

            decisionHandler(.cancel)
            if action.navigationType == .linkActivated,
               let scheme = destination.scheme?.lowercased(),
               scheme == "https" || scheme == "http" {
                UIApplication.shared.open(destination)
            } else if loadState == .loading {
                loadState = .failed
            }
        }

        func webView(
            _ webView: WKWebView,
            decidePolicyFor navigation: WKNavigationResponse,
            decisionHandler: @escaping (WKNavigationResponsePolicy) -> Void
        ) {
            if navigation.isForMainFrame {
                guard let response = navigation.response as? HTTPURLResponse,
                      let destination = response.url,
                      isWebsiteOrigin(destination),
                      response.statusCode < 500,
                      navigation.canShowMIMEType else {
                    decisionHandler(.cancel)
                    loadState = .failed
                    return
                }
            }
            decisionHandler(.allow)
        }

        func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
            loadState = .ready
        }

        func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
            markFailure(error)
        }

        func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
            markFailure(error)
        }

        func webViewWebContentProcessDidTerminate(_ webView: WKWebView) {
            loadState = .failed
        }

        #if DEBUG
        func webView(
            _ webView: WKWebView,
            didReceive challenge: URLAuthenticationChallenge,
            completionHandler: @escaping (URLSession.AuthChallengeDisposition, URLCredential?) -> Void
        ) {
            let space = challenge.protectionSpace
            let host = space.host.lowercased()
            guard space.authenticationMethod == NSURLAuthenticationMethodServerTrust,
                  websiteURL.scheme == "https",
                  host.hasSuffix(".local"),
                  host == websiteURL.host?.lowercased(),
                  space.port == effectivePort(websiteURL),
                  let encoded = Bundle.main.object(forInfoDictionaryKey: "DevelopmentTrustAnchor") as? String,
                  !encoded.isEmpty else {
                completionHandler(.performDefaultHandling, nil)
                return
            }

            let base64 = encoded.replacingOccurrences(of: "_", with: "/").replacingOccurrences(of: "-", with: "+")
            guard let trust = space.serverTrust,
                  let certificateData = Data(base64Encoded: base64),
                  let anchor = SecCertificateCreateWithData(nil, certificateData as CFData),
                  SecTrustSetAnchorCertificates(trust, [anchor] as CFArray) == errSecSuccess,
                  SecTrustSetAnchorCertificatesOnly(trust, true) == errSecSuccess,
                  SecTrustSetPolicies(trust, SecPolicyCreateSSL(true, host as CFString)) == errSecSuccess,
                  SecTrustSetNetworkFetchAllowed(trust, false) == errSecSuccess,
                  SecTrustEvaluateWithError(trust, nil) else {
                completionHandler(.cancelAuthenticationChallenge, nil)
                return
            }

            completionHandler(.useCredential, URLCredential(trust: trust))
        }
        #endif

        private func markFailure(_ error: Error) {
            if (error as? URLError)?.code != .cancelled {
                loadState = .failed
            }
        }

        private func isWebsiteOrigin(_ url: URL) -> Bool {
            url.scheme?.lowercased() == websiteURL.scheme?.lowercased()
                && url.host?.lowercased() == websiteURL.host?.lowercased()
                && effectivePort(url) == effectivePort(websiteURL)
        }

        private func effectivePort(_ url: URL) -> Int {
            url.port ?? (url.scheme?.lowercased() == "https" ? 443 : 80)
        }
    }
}
