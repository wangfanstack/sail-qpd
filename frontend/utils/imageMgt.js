export const goodsImgMt = (image,l) => {
    let path = '/static/icon/error.png'
    let dl = 400
    if(l){
        dl = l;
    }
    if (image && image.url) {
        path = image.url + '?x-oss-process=image/resize,l_'+dl
    }

    return path;
}
