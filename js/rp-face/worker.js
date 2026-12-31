// tracking.js 1.1.3, BSD. Unmodified sources from https://www.npmjs.com/package/tracking/v/1.1.3
self.tracking = {};
importScripts('Math.js','DisjointSet.js','Image.js','ViolaJones.js','face.js');
self.onmessage = ({data:{pixels,w,h}}) => {
    const detector = tracking.ViolaJones;
    self.postMessage(detector.detect(pixels,w,h,1,1.2,1.5,0.1,detector.classifiers.face));
};
