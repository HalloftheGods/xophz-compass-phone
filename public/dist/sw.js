/**
 * Copyright 2018 Google Inc. All Rights Reserved.
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *     http://www.apache.org/licenses/LICENSE-2.0
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

// If the loader is already loaded, just stop.
if (!self.define) {
  let registry = {};

  // Used for `eval` and `importScripts` where we can't get script URL by other means.
  // In both cases, it's safe to use a global var because those functions are synchronous.
  let nextDefineUri;

  const singleRequire = (uri, parentUri) => {
    uri = new URL(uri + ".js", parentUri).href;
    return registry[uri] || (
      
        new Promise(resolve => {
          if ("document" in self) {
            const script = document.createElement("script");
            script.src = uri;
            script.onload = resolve;
            document.head.appendChild(script);
          } else {
            nextDefineUri = uri;
            importScripts(uri);
            resolve();
          }
        })
      
      .then(() => {
        let promise = registry[uri];
        if (!promise) {
          throw new Error(`Module ${uri} didn’t register its module`);
        }
        return promise;
      })
    );
  };

  self.define = (depsNames, factory) => {
    const uri = nextDefineUri || ("document" in self ? document.currentScript.src : "") || location.href;
    if (registry[uri]) {
      // Module is already loading or loaded.
      return;
    }
    let exports = {};
    const require = depUri => singleRequire(depUri, uri);
    const specialDeps = {
      module: { uri },
      exports,
      require
    };
    registry[uri] = Promise.all(depsNames.map(
      depName => specialDeps[depName] || require(depName)
    )).then(deps => {
      factory(...deps);
      return exports;
    });
  };
}
define(['./workbox-619edae6'], (function (workbox) { 'use strict';

  self.skipWaiting();
  workbox.clientsClaim();
  /**
   * The precacheAndRoute() method efficiently caches and responds to
   * requests for URLs in the manifest.
   * See https://goo.gl/S9QRab
   */
  workbox.precacheAndRoute([{
    "url": "registerSW.js",
    "revision": "4eadf16e410bf73555ac1149542d876b"
  }, {
    "url": "webfonts/fa-solid-900.woff2",
    "revision": "dbf1fc91f1beec2915123257ea4d58ef"
  }, {
    "url": "webfonts/fa-solid-900.svg",
    "revision": "601eb47a1dd75cb133dd8be8f8e5510f"
  }, {
    "url": "webfonts/fa-regular-400.woff2",
    "revision": "a3d7d331957546ae10ad69bb44b83a04"
  }, {
    "url": "webfonts/fa-regular-400.svg",
    "revision": "e70221c01393a280c552b46acd239071"
  }, {
    "url": "webfonts/fa-light-300.woff2",
    "revision": "b33449667ce61388905a97b13f01ea16"
  }, {
    "url": "webfonts/fa-light-300.svg",
    "revision": "b3d910b716a9ddb821eeaf5303b2dc1f"
  }, {
    "url": "webfonts/fa-duotone-900.woff2",
    "revision": "923bc494d832c471ee7b45ba38205fb9"
  }, {
    "url": "webfonts/fa-duotone-900.svg",
    "revision": "314e2724f029624a7167d3ef5198214a"
  }, {
    "url": "webfonts/fa-brands-400.woff2",
    "revision": "f4120760fb40152d1bdb109103063c13"
  }, {
    "url": "webfonts/fa-brands-400.svg",
    "revision": "5bfa00172e97473860a96f18b340f3f5"
  }, {
    "url": "assets/zap-BJpGbong.js",
    "revision": null
  }, {
    "url": "assets/user-plus-SKwNUxy1.js",
    "revision": null
  }, {
    "url": "assets/useQuestbookStore-2GsRixL3.js",
    "revision": null
  }, {
    "url": "assets/useQuestbookClientStore-DG1E4h7X.js",
    "revision": null
  }, {
    "url": "assets/search-CVtpWSL2.js",
    "revision": null
  }, {
    "url": "assets/message-square-C39L3U0q.js",
    "revision": null
  }, {
    "url": "assets/index-wVtHDGF9.js",
    "revision": null
  }, {
    "url": "assets/index-DW4UYJCm.css",
    "revision": null
  }, {
    "url": "assets/inbox-Bllckp0k.js",
    "revision": null
  }, {
    "url": "assets/folder-lock-CXwuPZft.js",
    "revision": null
  }, {
    "url": "assets/fa-solid-900-zJJCaBLX.svg",
    "revision": null
  }, {
    "url": "assets/fa-solid-900-CYmgTyZd.woff2",
    "revision": null
  }, {
    "url": "assets/fa-regular-400-D7GIZYaW.svg",
    "revision": null
  }, {
    "url": "assets/fa-regular-400-BMnJ9gFZ.woff2",
    "revision": null
  }, {
    "url": "assets/fa-light-300-JjeHsR9Q.woff2",
    "revision": null
  }, {
    "url": "assets/fa-light-300-DPjzRXa1.svg",
    "revision": null
  }, {
    "url": "assets/fa-duotone-900-kg1a_TEX.svg",
    "revision": null
  }, {
    "url": "assets/fa-duotone-900-ePr-_0-U.woff2",
    "revision": null
  }, {
    "url": "assets/fa-brands-400-CUMtpxsL.svg",
    "revision": null
  }, {
    "url": "assets/fa-brands-400-BoGazL5X.woff2",
    "revision": null
  }, {
    "url": "assets/debug-DxLV1sTV.js",
    "revision": null
  }, {
    "url": "assets/credit-card-BXcaGofW.js",
    "revision": null
  }, {
    "url": "assets/createLucideIcon-D0JDd8nH.js",
    "revision": null
  }, {
    "url": "assets/clock-jZzCgf4e.js",
    "revision": null
  }, {
    "url": "assets/circle-check-B2aAlStM.js",
    "revision": null
  }, {
    "url": "assets/calendar-BOhivO4F.js",
    "revision": null
  }, {
    "url": "assets/book-user-GJvRo8CI.js",
    "revision": null
  }, {
    "url": "assets/bazaarUtils-DukfKfhv.js",
    "revision": null
  }, {
    "url": "assets/api-Bj8X5DJP.js",
    "revision": null
  }, {
    "url": "assets/SmokeBackground-D-_6jvBs.js",
    "revision": null
  }, {
    "url": "assets/SmokeBackground-BV_Wki_N.css",
    "revision": null
  }, {
    "url": "assets/QuestbookSettingsView-jbgt23n2.css",
    "revision": null
  }, {
    "url": "assets/QuestbookSettingsView-COjzuDUs.js",
    "revision": null
  }, {
    "url": "assets/QuestbookPipelineView-Dl1xV62t.css",
    "revision": null
  }, {
    "url": "assets/QuestbookPipelineView-CZ57YslX.js",
    "revision": null
  }, {
    "url": "assets/QuestbookOnboardView-b0iJmk01.css",
    "revision": null
  }, {
    "url": "assets/QuestbookOnboardView-BaTydNLJ.js",
    "revision": null
  }, {
    "url": "assets/QuestbookInboxView-CbAUomJR.css",
    "revision": null
  }, {
    "url": "assets/QuestbookInboxView-CP7pPDpo.js",
    "revision": null
  }, {
    "url": "assets/QuestbookDirectoryView-CHlv26Km.js",
    "revision": null
  }, {
    "url": "assets/QuestbookDirectoryView-BZmyiEZX.css",
    "revision": null
  }, {
    "url": "assets/QuestbookCalendarView-D9SaP0w1.css",
    "revision": null
  }, {
    "url": "assets/QuestbookCalendarView-BztRjLSU.js",
    "revision": null
  }, {
    "url": "assets/QuestbookActivityView-BxZEYGxM.js",
    "revision": null
  }, {
    "url": "assets/QuestbookActivityView-BMi_lZwG.css",
    "revision": null
  }, {
    "url": "assets/PricingView-fVJUgFtx.js",
    "revision": null
  }, {
    "url": "assets/PricingView-Bc6epDoY.css",
    "revision": null
  }, {
    "url": "assets/PresentationView-Cp4Pyomq.js",
    "revision": null
  }, {
    "url": "assets/PresentationView-CO0-vhsL.css",
    "revision": null
  }, {
    "url": "assets/ClientVaultView-Df9gLvVs.js",
    "revision": null
  }, {
    "url": "assets/ClientTasksView-D20vEXKn.css",
    "revision": null
  }, {
    "url": "assets/ClientTasksView-CY_6HnCN.js",
    "revision": null
  }, {
    "url": "assets/ClientMessagesView-DZtGKEpP.js",
    "revision": null
  }, {
    "url": "assets/ClientBillingView-yaM0MLpi.js",
    "revision": null
  }, {
    "url": "assets/BazaarProductsView-KFegLKiT.css",
    "revision": null
  }, {
    "url": "assets/BazaarProductsView-Ci9enYjI.js",
    "revision": null
  }, {
    "url": "assets/BazaarProcurementView-tSWx5m_z.css",
    "revision": null
  }, {
    "url": "assets/BazaarProcurementView-DQYfh-hs.js",
    "revision": null
  }, {
    "url": "assets/BazaarPosView-DNDWkyy-.css",
    "revision": null
  }, {
    "url": "assets/BazaarPosView-Cv2UGgA0.js",
    "revision": null
  }, {
    "url": "assets/BazaarOrdersView-DPnI-GTJ.css",
    "revision": null
  }, {
    "url": "assets/BazaarOrdersView-DJBL4fUV.js",
    "revision": null
  }, {
    "url": "assets/BazaarDashView-DxeTSc6B.js",
    "revision": null
  }, {
    "url": "assets/BazaarDashView-BaL067AE.css",
    "revision": null
  }, {
    "url": "manifest.webmanifest",
    "revision": "21f7b7f178811da730d183256b37b549"
  }], {});
  workbox.cleanupOutdatedCaches();

}));
