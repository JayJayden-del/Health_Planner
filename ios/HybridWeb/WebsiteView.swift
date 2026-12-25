import SwiftUI
#if DEBUG
import Security
#endif
import UIKit
import WebKit

// 웹뷰의 현재 로드 상태
enum PageLoadState {
    case loading
    case ready
    case failed
}

// SwiftUI에서 WKWebView를 사용하기 위한 브리지 뷰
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

    // 동일 출처 내 탐색만 웹뷰에서 허용하고 외부 링크는 Safari로 넘기는 내비게이션 델리게이트
    final class Coordinator: NSObject, WKNavigationDelegate {
        let websiteURL: URL
        @Binding var loadState: PageLoadState

        init(websiteURL: URL, loadState: Binding<PageLoadState>) {
            self.websiteURL = websiteURL
            self._loadState = loadState
        }

        // 링크 이동 시 앱 서버와 같은 출처면 웹뷰에서 열고, 외부 HTTPS/HTTP 링크는 시스템 브라우저로 연다.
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

        // 메인 프레임 응답이 동일 출처이고 5xx 서버 오류가 아닌지 확인한다.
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
        // Debug 빌드 전용: Mac 로컬 `.local` 개발 서버의 자체 서명 CA 인증서를 앱 내 번들 앵커로 검증한다.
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

        // 사용자 이동 취소(cancelled)를 제외한 로드 오류만 실패 화면으로 전환한다.
        private func markFailure(_ error: Error) {
            if (error as? URLError)?.code != .cancelled {
                loadState = .failed
            }
        }

        // 대상 URL이 설정된 앱 서버와 스킴·호스트·포트가 모두 일치하는지 판별한다.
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
