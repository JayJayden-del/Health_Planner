import SwiftUI

// Health Planner iOS 앱 진입점: WKWebView로 PHP 웹 앱을 감싸고 로딩·오류 상태를 관리한다.
@main
struct HybridWebApp: App {
    var body: some Scene {
        WindowGroup {
            ContentView()
        }
    }
}

private struct ContentView: View {
    @State private var loadState = PageLoadState.loading
    // 재시도 시 WebsiteView의 SwiftUI ID를 증가시켜 웹뷰를 새로 생성·재요청한다.
    @State private var attempt = 0

    var body: some View {
        if let url = websiteURL {
            ZStack {
                WebsiteView(url: url, loadState: $loadState)
                    .id(attempt)
                    .accessibilityHidden(loadState != .ready)

                switch loadState {
                case .loading:
                    ProgressView("사이트를 여는 중")
                        .frame(maxWidth: .infinity, maxHeight: .infinity)
                        .background(Color(uiColor: .systemBackground))
                case .failed:
                    VStack(spacing: 16) {
                        Text("사이트를 열 수 없습니다")
                            .font(.headline)
                        Text("네트워크 연결과 사이트 주소를 확인해 주세요.")
                        Button("다시 시도") {
                            loadState = .loading
                            attempt += 1
                        }
                        .buttonStyle(.borderedProminent)
                    }
                    .multilineTextAlignment(.center)
                    .padding(24)
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
                    .background(Color(uiColor: .systemBackground))
                case .ready:
                    EmptyView()
                }
            }
        } else {
            VStack(spacing: 12) {
                Text("사이트 주소를 설정해 주세요")
                    .font(.headline)
                #if DEBUG
                Text("Xcode의 개발용 웹 주소를 설정한 뒤 앱을 다시 빌드해 주세요.")
                #else
                Text("iOS 프로젝트의 Info.plist에서 WebsiteURL에 PHP 사이트의 HTTPS 주소를 입력하세요.")
                #endif
            }
            .multilineTextAlignment(.center)
            .padding(24)
        }
    }

    // Info.plist의 WebsiteURL을 검증한다. Release는 HTTPS만, Debug 시뮬레이터는 localhost HTTP도 허용한다.
    private var websiteURL: URL? {
        let configuredAddress = Bundle.main.object(forInfoDictionaryKey: "WebsiteURL") as? String
        let address = configuredAddress?.trimmingCharacters(in: .whitespacesAndNewlines) ?? ""

        #if DEBUG && targetEnvironment(simulator)
        if address.isEmpty {
            return URL(string: "http://localhost:8000/")
        }
        #endif

        guard let url = URL(string: address),
              let scheme = url.scheme?.lowercased(),
              let host = url.host?.lowercased(), !host.isEmpty,
              url.user == nil, url.password == nil else {
            return nil
        }

        #if DEBUG
        if scheme == "http" && host == "localhost" {
            return url
        }
        #endif

        return scheme == "https" ? url : nil
    }
}
